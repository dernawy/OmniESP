#pragma once

#include <Arduino.h>
#include <esp_heap_caps.h>

class UARTAudioProtocol
{
public:

    //----------------------------------------------------------
    // Packet Types
    //----------------------------------------------------------

    enum PacketType : uint8_t
    {
        AUDIO   = 0x01,
        COMMAND = 0x02,
        CONFIG  = 0x03
    };

    //----------------------------------------------------------
    // Receiver Configuration
    //----------------------------------------------------------

    struct ReceiverConfig
    {
        char speakerName[64];
        uint32_t loraFrequency;
        uint8_t  txOutputPower;
        uint8_t  loraBandwidth;
        uint8_t  loraSpreadingFactor;
        uint8_t  loraCodingRate;
        uint8_t  loraPreambleLength;
        bool     loraFixLengthPayloadOn;
        bool     loraIqInversionOn;
        uint16_t rxTimeoutValue;
        uint16_t bufferSize;
    };

    //----------------------------------------------------------
    // Commands
    //----------------------------------------------------------

    enum Command : uint8_t
    {
        CMD_PLAY     = 0x01,
        CMD_PAUSE    = 0x02,
        CMD_STOP     = 0x03,
        CMD_NEXT     = 0x04,
        CMD_PREVIOUS = 0x05,
        CMD_VOLUME   = 0x06,
        CMD_MUTE     = 0x07,
        CMD_UNMUTE   = 0x08
    };

    //----------------------------------------------------------
    // Command Packet
    //----------------------------------------------------------

    struct CommandPacket
    {
        Command command;
        uint16_t value;
    };

    //----------------------------------------------------------
    // Constructor
    //----------------------------------------------------------

    UARTAudioProtocol();

    ~UARTAudioProtocol();

    //----------------------------------------------------------
    // UART
    //----------------------------------------------------------

    void setUseType(String type){_use_type = type;};
    String getUseType(){return _use_type;};

    void setTxBufferSize(size_t size){_txBufferSize = size;};
    size_t getTxBufferSize(){return _txBufferSize;};

    void setRxBufferSize(size_t size){_rxBufferSize = size;};
    size_t getRxBufferSize(){return _rxBufferSize;};

    bool begin(uint32_t baud,  int8_t txPin, int8_t rxPin);

    void end();

    //----------------------------------------------------------
    // Sender
    //----------------------------------------------------------

    size_t sendAudio(const int16_t *samples, size_t count);

    bool sendCommand(Command cmd);

    bool sendCommand(Command cmd, uint16_t value);

    bool sendCommand(Command command, bool value);

    bool sendReceiverConfig(const ReceiverConfig& config);

    uint32_t txAudioUsed();

    uint32_t txAudioFree();

    uint32_t rxAudioUsed();

    uint32_t rxAudioFree();

    //----------------------------------------------------------
    // Receiver
    //----------------------------------------------------------

    size_t readAudio(int16_t *dest, size_t maxSamples);

    bool availableCommand();

    bool readCommand(CommandPacket &cmd);
	
	bool availableConfig();

    bool readConfig(ReceiverConfig &config);

    bool sendVolume(uint8_t volume);

private:

    //----------------------------------------------------------
    // UART
    //----------------------------------------------------------
    String _use_type;      // default = "UART_TX_COMMANDS" / possibles values ["UART_TX" or "UART_RX" or "UART_TXRX" or "UART_TX_COMMANDS" or "UART_RX_COMMANDS" or "UART_TXRX_COMMANDS"]
    size_t _txBufferSize;  // default = (8 * 1024) / must be set befor begin();
    size_t _rxBufferSize;  // default = (8 * 1024) / must be set befor begin();

    HardwareSerial _uart;

    static constexpr uint8_t HEADER1 = 0x55;
    static constexpr uint8_t HEADER2 = 0xAA;

    //----------------------------------------------------------
    // Buffer Sizes
    //----------------------------------------------------------

    //static constexpr uint32_t AUDIO_BUFFER_SAMPLES = 65536;
    static constexpr uint32_t AUDIO_BUFFER_SAMPLES = (16 * 1024);

    static constexpr uint16_t COMMAND_BUFFER_SIZE  = 128;

    static constexpr uint16_t AUDIO_PACKET_SAMPLES = 256;

    //----------------------------------------------------------
    // Audio TX Ring
    //----------------------------------------------------------

    int16_t *_txAudio;

    volatile uint32_t _txWrite;

    volatile uint32_t _txRead;

    //----------------------------------------------------------
    // Audio RX Ring
    //----------------------------------------------------------

    int16_t *_rxAudio;

    volatile uint32_t _rxWrite;

    volatile uint32_t _rxRead;

    //----------------------------------------------------------
    // Command TX Ring
    //----------------------------------------------------------

    CommandPacket *_txCommand;

    volatile uint16_t _txCmdWrite;

    volatile uint16_t _txCmdRead;

    //----------------------------------------------------------
    // Command RX Ring
    //----------------------------------------------------------

    CommandPacket *_rxCommand;

    volatile uint16_t _rxCmdWrite;

    volatile uint16_t _rxCmdRead;

    //----------------------------------------------------------
    // Tasks
    //----------------------------------------------------------

    TaskHandle_t _txTask;

    TaskHandle_t _rxTask;

    static void txTask(void *arg);

    static void rxTask(void *arg);

    void processTx();

    void processRx();

    //----------------------------------------------------------
    // Ring Buffers
    //----------------------------------------------------------

    size_t txAudioWrite(const int16_t *src, size_t samples);

    size_t txAudioRead(int16_t *dst, size_t samples);

    size_t rxAudioWrite(const int16_t *src, size_t samples);

    size_t rxAudioRead(int16_t *dst, size_t samples);

    bool txCommandWrite(const CommandPacket &cmd);

    bool txCommandRead(CommandPacket &cmd);

    bool rxCommandWrite(const CommandPacket &cmd);

    bool rxCommandRead(CommandPacket &cmd);

    

    //----------------------------------------------------------
    // Packet
    //----------------------------------------------------------

    bool sendPacket(PacketType type, const uint8_t *payload, uint16_t length);

    bool receivePacket(uint8_t *payload);

    uint16_t crc16(const uint8_t *data, uint16_t length);

    //----------------------------------------------------------
    // Memory
    //----------------------------------------------------------

    bool allocateBuffers();

    void releaseBuffers();

    void *allocateMemory(size_t bytes);

    //----------------------------------------------------------
    // Config TX
    //----------------------------------------------------------

    ReceiverConfig _txConfig; // to send config if the device used as TX
	
	ReceiverConfig _rxConfig; // to receive config if the device used as RX
    
    volatile bool _txConfigPending;
	
	volatile bool _rxConfigAvailable;
};