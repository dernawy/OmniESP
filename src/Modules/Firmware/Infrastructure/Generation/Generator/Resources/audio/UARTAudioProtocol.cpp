#include "UARTAudioProtocol.h"


//////////////////////////////////////////////////////////////
// Constructor
//////////////////////////////////////////////////////////////

UARTAudioProtocol::UARTAudioProtocol(): _uart(2){

    _use_type          = "UART_TX_COMMANDS";
    _txBufferSize      = (8 * 1024);
    _rxBufferSize      = (8 * 1024);
    _txAudio           = nullptr;
    _rxAudio           = nullptr;
    _txCommand         = nullptr;
    _rxCommand         = nullptr;
    _txWrite           = 0;
    _txRead            = 0;
    _rxWrite           = 0;
    _rxRead            = 0;
    _txCmdWrite        = 0;
    _txCmdRead         = 0;
    _rxCmdWrite        = 0;
    _rxCmdRead         = 0;
    _txTask            = nullptr;
    _rxTask            = nullptr;
    _txConfigPending   = false;
    _rxConfigAvailable = false;
}

//////////////////////////////////////////////////////////////
// Destructor
//////////////////////////////////////////////////////////////

UARTAudioProtocol::~UARTAudioProtocol()
{
    end();
}

//////////////////////////////////////////////////////////////
// End
//////////////////////////////////////////////////////////////

void UARTAudioProtocol::end()
{
    if (_txTask)
    {
        vTaskDelete(_txTask);
        _txTask = nullptr;
    }

    if (_rxTask)
    {
        vTaskDelete(_rxTask);
        _rxTask = nullptr;
    }

    _uart.end();

    releaseBuffers();
}

//////////////////////////////////////////////////////////////
// Allocate PSRAM Buffers
//////////////////////////////////////////////////////////////

bool UARTAudioProtocol::allocateBuffers()
{
    if(_use_type.equals("UART_TX")){

        _txAudio = (int16_t *)allocateMemory( AUDIO_BUFFER_SAMPLES * sizeof(int16_t));

        if (_txAudio == nullptr)
            return false;

        memset(_txAudio, 0, AUDIO_BUFFER_SAMPLES * sizeof(int16_t));
    }
    
    if(_use_type.equals("UART_RX")){

        _rxAudio = (int16_t *)allocateMemory( AUDIO_BUFFER_SAMPLES * sizeof(int16_t));

        if (_rxAudio == nullptr)
            return false;

        memset(_rxAudio, 0, AUDIO_BUFFER_SAMPLES * sizeof(int16_t));
    }

    if(_use_type.equals("UART_TXRX")){

        _txAudio = (int16_t *)allocateMemory( AUDIO_BUFFER_SAMPLES * sizeof(int16_t));

        if (_txAudio == nullptr)
            return false;

        _rxAudio = (int16_t *)allocateMemory( AUDIO_BUFFER_SAMPLES * sizeof(int16_t));

        if (_rxAudio == nullptr)
            return false;

        memset(_txAudio, 0, AUDIO_BUFFER_SAMPLES * sizeof(int16_t));
        memset(_rxAudio, 0, AUDIO_BUFFER_SAMPLES * sizeof(int16_t));
    }

    if(_use_type.equals("UART_TX_COMMANDS")){

        _txAudio = (int16_t *)allocateMemory( AUDIO_BUFFER_SAMPLES * sizeof(int16_t));

        if (_txAudio == nullptr)
            return false;

        _txCommand = (CommandPacket *)allocateMemory( COMMAND_BUFFER_SIZE * sizeof(CommandPacket));

        if (_txCommand == nullptr)
            return false;


        memset(_txAudio, 0, AUDIO_BUFFER_SAMPLES * sizeof(int16_t));
        memset(_txCommand, 0, COMMAND_BUFFER_SIZE * sizeof(CommandPacket));
    }

    if(_use_type.equals("UART_RX_COMMANDS")){

        _rxAudio = (int16_t *)allocateMemory( AUDIO_BUFFER_SAMPLES * sizeof(int16_t));

        if (_rxAudio == nullptr)
            return false;

        _rxCommand = (CommandPacket *)allocateMemory(COMMAND_BUFFER_SIZE * sizeof(CommandPacket)); 
        
        if (_rxCommand == nullptr)
            return false;

        memset(_rxAudio, 0, AUDIO_BUFFER_SAMPLES * sizeof(int16_t));
        memset(_rxCommand, 0, COMMAND_BUFFER_SIZE * sizeof(CommandPacket));
    }

    if(_use_type.equals("UART_TXRX_COMMANDS")){

        _txAudio = (int16_t *)allocateMemory( AUDIO_BUFFER_SAMPLES * sizeof(int16_t));

        if (_txAudio == nullptr)
            return false;

        _rxAudio = (int16_t *)allocateMemory( AUDIO_BUFFER_SAMPLES * sizeof(int16_t));

        if (_rxAudio == nullptr)
            return false;


        _txCommand = (CommandPacket *)allocateMemory( COMMAND_BUFFER_SIZE * sizeof(CommandPacket));

        if (_txCommand == nullptr)
            return false;

        _rxCommand = (CommandPacket *)allocateMemory(COMMAND_BUFFER_SIZE * sizeof(CommandPacket)); 
        
        if (_rxCommand == nullptr)
            return false;

        memset(_txAudio, 0, AUDIO_BUFFER_SAMPLES * sizeof(int16_t));
        memset(_rxAudio, 0, AUDIO_BUFFER_SAMPLES * sizeof(int16_t));
        memset(_txCommand, 0, COMMAND_BUFFER_SIZE * sizeof(CommandPacket));
        memset(_rxCommand, 0, COMMAND_BUFFER_SIZE * sizeof(CommandPacket));

    }

    return true;
}

//////////////////////////////////////////////////////////////
// Release Buffers
//////////////////////////////////////////////////////////////

void UARTAudioProtocol::releaseBuffers()
{
    if (_txAudio)
    {
        heap_caps_free(_txAudio);
        _txAudio = nullptr;
    }

    if (_rxAudio)
    {
        heap_caps_free(_rxAudio);
        _rxAudio = nullptr;
    }

    if (_txCommand)
    {
        heap_caps_free(_txCommand);
        _txCommand = nullptr;
    }

    if (_rxCommand)
    {
        heap_caps_free(_rxCommand);
        _rxCommand = nullptr;
    }
}

//////////////////////////////////////////////////////////////
// Allocate Memory
//////////////////////////////////////////////////////////////

void *UARTAudioProtocol::allocateMemory(size_t bytes)
{
    void *ptr = heap_caps_malloc(bytes, MALLOC_CAP_SPIRAM);

    if (ptr == nullptr)
    {
        ptr = heap_caps_malloc(bytes, MALLOC_CAP_INTERNAL);
    }

    return ptr;
}

//////////////////////////////////////////////////////////////
// Begin
//////////////////////////////////////////////////////////////

bool UARTAudioProtocol::begin(uint32_t baud, int8_t txPin, int8_t rxPin)
{
    if (!allocateBuffers())
        return false;

    Serial.printf("UART ..... USE TYPE [%s] - TX BUFFER SIZE [%d] - RX BUFFER SIZE [%d]\n", _use_type.c_str(), _txBufferSize, _rxBufferSize);
    
    if(_use_type.equals("UART_TX") || _use_type.equals("UART_TX_COMMANDS")){

        _uart.setTxBufferSize(_txBufferSize);
        _uart.begin(baud, SERIAL_8N1, rxPin, txPin);

        xTaskCreatePinnedToCore(txTask, "UART TX", 4096, this, 2, &_txTask, 0);
    }

    if(_use_type.equals("UART_RX") || _use_type.equals("UART_RX_COMMANDS")){

        _uart.setRxBufferSize(_rxBufferSize);
        _uart.begin(baud, SERIAL_8N1, rxPin, txPin);

        xTaskCreatePinnedToCore(rxTask, "UART RX", 4096, this, 2, &_rxTask, 0);
    }

    if(_use_type.equals("UART_TXRX") || _use_type.equals("UART_TXRX_COMMANDS")){

        _uart.setTxBufferSize(_txBufferSize);
        _uart.setRxBufferSize(_rxBufferSize);
        _uart.begin(baud, SERIAL_8N1, rxPin, txPin);

        xTaskCreatePinnedToCore(txTask, "UART TX", 4096, this, 2, &_txTask, 0);

        xTaskCreatePinnedToCore(rxTask, "UART RX", 4096, this, 2, &_rxTask, 0);

    }

    return true;
}

//////////////////////////////////////////////////////////////
// TX Audio Used
//////////////////////////////////////////////////////////////

uint32_t UARTAudioProtocol::txAudioUsed()
{
    uint32_t w = _txWrite;
    uint32_t r = _txRead;

    if (w >= r)
        return w - r;

    return AUDIO_BUFFER_SAMPLES - (r - w);
}

//////////////////////////////////////////////////////////////
// TX Audio Free
//////////////////////////////////////////////////////////////

uint32_t UARTAudioProtocol::txAudioFree()
{
    return (AUDIO_BUFFER_SAMPLES - 1) - txAudioUsed();
}

//////////////////////////////////////////////////////////////
// TX Audio Write
//////////////////////////////////////////////////////////////

size_t UARTAudioProtocol::txAudioWrite(const int16_t *src, size_t samples)
{
    if (_txAudio == nullptr)
    {
        Serial.println("ERROR: txAudioWrite: _txAudio == NULL");
        return 0;
    }

    if (src == nullptr)
    {
        Serial.println("ERROR: txAudioWrite: src == NULL");
        return 0;
    }
    size_t freeSamples = txAudioFree();

    if (samples > freeSamples)
        samples = freeSamples;

    uint32_t w = _txWrite;

    for (size_t i = 0; i < samples; i++)
    {
        _txAudio[w++] = src[i];

        if (w >= AUDIO_BUFFER_SAMPLES)
            w = 0;
    }

    _txWrite = w;

    return samples;
}

//////////////////////////////////////////////////////////////
// TX Audio Read
//////////////////////////////////////////////////////////////

size_t UARTAudioProtocol::txAudioRead(int16_t *dst, size_t maxSamples)
{
    size_t used = txAudioUsed();

    if (maxSamples > used)
        maxSamples = used;

    uint32_t r = _txRead;

    for (size_t i = 0; i < maxSamples; i++)
    {
        dst[i] = _txAudio[r++];

        if (r >= AUDIO_BUFFER_SAMPLES)
            r = 0;
    }

    _txRead = r;

    return maxSamples;
}

//////////////////////////////////////////////////////////////
// Send Audio
//////////////////////////////////////////////////////////////

size_t UARTAudioProtocol::sendAudio(const int16_t *samples, size_t count)
{
    return txAudioWrite(samples, count);
}

//=================================================================================================//

//////////////////////////////////////////////////////////////
// RX Audio Used
//////////////////////////////////////////////////////////////

uint32_t UARTAudioProtocol::rxAudioUsed()
{
    uint32_t w = _rxWrite;
    uint32_t r = _rxRead;

    if (w >= r)
        return w - r;

    return AUDIO_BUFFER_SAMPLES - (r - w);
}

//////////////////////////////////////////////////////////////
// RX Audio Free
//////////////////////////////////////////////////////////////

uint32_t UARTAudioProtocol::rxAudioFree()
{
    return (AUDIO_BUFFER_SAMPLES - 1) - rxAudioUsed();
}

//////////////////////////////////////////////////////////////
// RX Audio Write
//////////////////////////////////////////////////////////////

size_t UARTAudioProtocol::rxAudioWrite(const int16_t *src, size_t samples)
{
    size_t freeSamples = rxAudioFree();

    if (samples > freeSamples)
        samples = freeSamples;

    uint32_t w = _rxWrite;

    for (size_t i = 0; i < samples; i++)
    {
        _rxAudio[w++] = src[i];

        if (w >= AUDIO_BUFFER_SAMPLES)
            w = 0;
    }

    _rxWrite = w;

    return samples;
}

//////////////////////////////////////////////////////////////
// RX Audio Read
//////////////////////////////////////////////////////////////

size_t UARTAudioProtocol::rxAudioRead(int16_t *dst, size_t maxSamples)
{
    size_t used = rxAudioUsed();

    if (maxSamples > used)
        maxSamples = used;

    uint32_t r = _rxRead;

    for (size_t i = 0; i < maxSamples; i++)
    {
        dst[i] = _rxAudio[r++];

        if (r >= AUDIO_BUFFER_SAMPLES)
            r = 0;
    }

    _rxRead = r;

    return maxSamples;
}

//////////////////////////////////////////////////////////////
// Read Audio
//////////////////////////////////////////////////////////////

size_t UARTAudioProtocol::readAudio(int16_t *dest, size_t maxSamples)
{
    return rxAudioRead(dest, maxSamples);
}

//////////////////////////////////////////////////////////////
// TX Command Write
//////////////////////////////////////////////////////////////

bool UARTAudioProtocol::txCommandWrite(const CommandPacket &cmd)
{
    uint16_t next = _txCmdWrite + 1;

    if (next >= COMMAND_BUFFER_SIZE)
        next = 0;

    if (next == _txCmdRead)
        return false;

    _txCommand[_txCmdWrite] = cmd;

    _txCmdWrite = next;

    return true;
}

//////////////////////////////////////////////////////////////
// TX Command Read
//////////////////////////////////////////////////////////////

bool UARTAudioProtocol::txCommandRead(CommandPacket &cmd)
{
    if (_txCmdRead == _txCmdWrite)
        return false;

    cmd = _txCommand[_txCmdRead];

    _txCmdRead = (_txCmdRead + 1);

    if (_txCmdRead >= COMMAND_BUFFER_SIZE)
        _txCmdRead = 0;

    return true;
}

//////////////////////////////////////////////////////////////
// Send Command
//////////////////////////////////////////////////////////////

bool UARTAudioProtocol::sendCommand(Command cmd)
{
    CommandPacket packet;

    packet.command = cmd;
    packet.value   = 0;

    return txCommandWrite(packet);
}

//////////////////////////////////////////////////////////////
// Send Command + Value
//////////////////////////////////////////////////////////////

bool UARTAudioProtocol::sendCommand(Command cmd, uint16_t value)
{
    CommandPacket packet;

    packet.command = cmd;
    packet.value   = value;

    return txCommandWrite(packet);
}

//////////////////////////////////////////////////////////////
// Send Command + Value (bool)
//////////////////////////////////////////////////////////////

bool UARTAudioProtocol::sendCommand(Command command, bool value)
{
    CommandPacket packet;

    packet.command = command;
    packet.value   = value ? 1 : 0;

    return txCommandWrite(packet);
}

//////////////////////////////////////////////////////////////
// RX Command Write
//////////////////////////////////////////////////////////////

bool UARTAudioProtocol::rxCommandWrite(const CommandPacket &cmd)
{
    uint16_t next = _rxCmdWrite + 1;

    if (next >= COMMAND_BUFFER_SIZE)
        next = 0;

    if (next == _rxCmdRead)
        return false;

    _rxCommand[_rxCmdWrite] = cmd;

    _rxCmdWrite = next;

    return true;
}

//////////////////////////////////////////////////////////////
// RX Command Read
//////////////////////////////////////////////////////////////

bool UARTAudioProtocol::rxCommandRead(CommandPacket &cmd)
{
    if (_rxCmdRead == _rxCmdWrite)
        return false;

    cmd = _rxCommand[_rxCmdRead];

    _rxCmdRead = (_rxCmdRead + 1);

    if (_rxCmdRead >= COMMAND_BUFFER_SIZE)
        _rxCmdRead = 0;

    return true;
}

//////////////////////////////////////////////////////////////
// Available Command
//////////////////////////////////////////////////////////////

bool UARTAudioProtocol::availableCommand()
{
    return (_rxCmdRead != _rxCmdWrite);
}

//////////////////////////////////////////////////////////////
// Read Command
//////////////////////////////////////////////////////////////

bool UARTAudioProtocol::readCommand(CommandPacket &cmd)
{
    return rxCommandRead(cmd);
}

//////////////////////////////////////////////////////////////
// Set volum on sender if speaker support it
//////////////////////////////////////////////////////////////
bool UARTAudioProtocol::sendVolume(uint8_t volume)
{
    if (volume > 100)
        volume = 100;

    CommandPacket packet;

    packet.command = CMD_VOLUME;
    packet.value   = volume;

    return txCommandWrite(packet);
}

//////////////////////////////////////////////////////////////
// Send Packet
//////////////////////////////////////////////////////////////

bool UARTAudioProtocol::sendPacket(PacketType type, const uint8_t *payload, uint16_t length)
{
    _uart.write(HEADER1);
    _uart.write(HEADER2);

    _uart.write((uint8_t)type);

    _uart.write((uint8_t)(length >> 8));
    _uart.write((uint8_t)(length & 0xFF));

    if (length)
    {
        _uart.write(payload, length);
    }

    //--------------------------------------------------
    // CRC16  <-- ADD THIS BLOCK
    //--------------------------------------------------

    uint16_t crc = crc16(payload, length);

    _uart.write((uint8_t)(crc >> 8));
    _uart.write((uint8_t)(crc & 0xFF));

    return true;
}

//////////////////////////////////////////////////////////////
// TX Task
//////////////////////////////////////////////////////////////

void UARTAudioProtocol::txTask(void *arg)
{
    UARTAudioProtocol *self = static_cast<UARTAudioProtocol *>(arg);

    self->processTx();

    vTaskDelete(nullptr);
}

//////////////////////////////////////////////////////////////
// TX Worker
//////////////////////////////////////////////////////////////

void UARTAudioProtocol::processTx()
{
    int16_t audio[AUDIO_PACKET_SAMPLES];

    CommandPacket command;

    while (true)
    {

        //--------------------------------------------------
        // Send Receiver Configuration
        //--------------------------------------------------

        if (_txConfigPending)
        {
            if (_txConfig.bufferSize)
            {
                Serial.println("TX SUCCESS");
                Serial.println(_txConfig.bufferSize);
            }
            else
            {
                Serial.println("ERROR: _txAudio is NULL!");
                Serial.println(_txConfig.bufferSize);
                return;
            }

            _txConfigPending = false;

            sendPacket(CONFIG, (uint8_t *)&_txConfig, sizeof(ReceiverConfig));

            continue;
        }   

        //--------------------------------------------------
        // Send Commands
        //--------------------------------------------------

        if (txCommandRead(command))
        {
            sendPacket(COMMAND, (uint8_t *)&command, sizeof(CommandPacket));

            continue;
        }

        //--------------------------------------------------
        // Send Audio
        //--------------------------------------------------

        size_t samples = txAudioRead(audio, AUDIO_PACKET_SAMPLES);

        if (samples)
        {
            sendPacket(AUDIO, (uint8_t *)audio, samples * sizeof(int16_t));

            continue;
        }

        //--------------------------------------------------
        // Nothing to send
        //--------------------------------------------------

        vTaskDelay(10);
    }
}

//////////////////////////////////////////////////////////////
// RX Task
//////////////////////////////////////////////////////////////

void UARTAudioProtocol::rxTask(void *arg)
{
    UARTAudioProtocol *self = static_cast<UARTAudioProtocol *>(arg);

    self->processRx();

    vTaskDelete(nullptr);
}

//////////////////////////////////////////////////////////////
// RX Worker
//////////////////////////////////////////////////////////////

void UARTAudioProtocol::processRx()
{
    uint8_t payload[AUDIO_PACKET_SAMPLES * sizeof(int16_t)];

    while (true)
    {
        if (!receivePacket(payload))
        {
            vTaskDelay(1);
        }
    }
}

//////////////////////////////////////////////////////////////
// Receive Packet
//////////////////////////////////////////////////////////////

bool UARTAudioProtocol::receivePacket(uint8_t *payload)
{
    //--------------------------------------------------
    // Synchronize on packet header
    //--------------------------------------------------

    while (true)
    {
        while (_uart.available() == 0)
        {
            vTaskDelay(1);
        }

        if (_uart.read() != HEADER1)
            continue;

        while (_uart.available() == 0)
        {
            vTaskDelay(1);
        }

        uint8_t b = _uart.read();

        if (b == HEADER2)
            break;

        // If another HEADER1 immediately follows,
        // don't lose synchronization.
        if (b == HEADER1)
        {
            while (_uart.available() == 0)
            {
                vTaskDelay(1);
            }

            if (_uart.read() == HEADER2)
                break;
        }
    }

    //--------------------------------------------------
    // Wait for Type + Length
    //--------------------------------------------------

    while (_uart.available() < 3)
    {
        vTaskDelay(1);
    }

    //--------------------------------------------------
    // Packet Type
    //--------------------------------------------------

    PacketType type = (PacketType)_uart.read();

    //--------------------------------------------------
    // Length
    //--------------------------------------------------

    uint16_t length = ((uint16_t)_uart.read() << 8);

    length |= _uart.read();

    //--------------------------------------------------
    // Validate packet
    //--------------------------------------------------

    if (type == AUDIO)
    {
        if (length != AUDIO_PACKET_SAMPLES * sizeof(int16_t))
            return false;
    }
    else if (type == COMMAND)
    {
        if (length != sizeof(CommandPacket))
            return false;
    }
    else if (type == CONFIG)
    {
        if (length != sizeof(ReceiverConfig))
            return false;
    }
    else
    {
        return false;
    }

    //--------------------------------------------------
    // Wait payload
    //--------------------------------------------------

    while (_uart.available() < length)
    {
        vTaskDelay(1);
    }

    //--------------------------------------------------
    // Read payload
    //--------------------------------------------------

    if (_uart.readBytes((char *)payload, length) != length)
        return false;

    //--------------------------------------------------
    // Wait CRC16
    //--------------------------------------------------

    while (_uart.available() < 2)
    {
        vTaskDelay(1);
    }

    //--------------------------------------------------
    // Read CRC16
    //--------------------------------------------------

    uint16_t crcRx = ((uint16_t)_uart.read() << 8);

    crcRx |= _uart.read();

    //--------------------------------------------------
    // Verify CRC16
    //--------------------------------------------------

    uint16_t crcCalc = crc16(payload, length);

    if (crcCalc != crcRx)
    {
        return false;
    }
        
    //--------------------------------------------------
    // Audio
    //--------------------------------------------------

    if (type == AUDIO)
    {
        rxAudioWrite((int16_t *)payload, length / sizeof(int16_t));

        return true;
    }

    //--------------------------------------------------
    // Command
    //--------------------------------------------------

    if (type == COMMAND)
    {
        CommandPacket cmd;

        memcpy(&cmd, payload, sizeof(CommandPacket));

        rxCommandWrite(cmd);

        return true;
    }

    //--------------------------------------------------
    // Configuration
    //--------------------------------------------------

    if (type == CONFIG)
    {
        ReceiverConfig config;

        memcpy(&config, payload, sizeof(ReceiverConfig));

        // Configuration received.
        // Receiver application will handle it here.

        return true;
    }

    return false;
}

uint16_t UARTAudioProtocol::crc16(const uint8_t *data, uint16_t length)
{
    uint16_t crc = 0xFFFF;

    while (length--)
    {
        crc ^= (uint16_t)(*data++) << 8;

        for (uint8_t i = 0; i < 8; i++)
        {
            if (crc & 0x8000)
                crc = (crc << 1) ^ 0x1021;
            else
                crc <<= 1;
        }
    }

    return crc;
}

//////////////////////////////////////////////////////////////
// Receiver Config
//////////////////////////////////////////////////////////////

bool UARTAudioProtocol::sendReceiverConfig(const ReceiverConfig& config)
{
    _txConfig        = config;
    _txConfigPending = true;

    return true;
}



