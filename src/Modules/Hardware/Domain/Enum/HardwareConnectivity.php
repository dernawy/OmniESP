<?php

namespace App\Modules\Hardware\Domain\Enum;

/**
 * Defines the connectivity capabilities available on a hardware model.
 *
 * These values describe communication technologies supported by the device.
 * Detailed physical interfaces and pin assignments are managed separately
 * by HardwareInterface and HardwareInterfacePinAssignment.
 */
enum HardwareConnectivity: string
{
    case WIFI = 'wifi';
    case BLUETOOTH = 'bluetooth';
    case BLUETOOTH_LE = 'bluetooth_le';
    case ETHERNET = 'ethernet';
    case USB = 'usb';
    case UART = 'uart';
    case I2C = 'i2c';
    case SPI = 'spi';
    case I2S = 'i2s';
    case CAN = 'can';
    case SDIO = 'sdio';
    case LORA = 'lora';
    case CELLULAR = 'cellular';
    case ZIGBEE = 'zigbee';
    case THREAD = 'thread';
    case NFC = 'nfc';
    case HDMI = 'hdmi';
    case CSI = 'csi';
    case DSI = 'dsi';
    case PCIE = 'pcie';
    case OTHER = 'other';

    /**
     * Returns the human-readable name of the connectivity technology.
     */
    public function label(): string
    {
        return match ($this) {
            self::WIFI => 'Wi-Fi',
            self::BLUETOOTH => 'Bluetooth',
            self::BLUETOOTH_LE => 'Bluetooth Low Energy',
            self::ETHERNET => 'Ethernet',
            self::USB => 'USB',
            self::UART => 'UART',
            self::I2C => 'I²C',
            self::SPI => 'SPI',
            self::I2S => 'I²S',
            self::CAN => 'CAN bus',
            self::SDIO => 'SDIO',
            self::LORA => 'LoRa',
            self::CELLULAR => 'Cellular',
            self::ZIGBEE => 'Zigbee',
            self::THREAD => 'Thread',
            self::NFC => 'NFC',
            self::HDMI => 'HDMI',
            self::CSI => 'Camera Serial Interface',
            self::DSI => 'Display Serial Interface',
            self::PCIE => 'PCI Express',
            self::OTHER => 'Other',
        };
    }

    /**
     * Determines whether this connectivity technology is wireless.
     */
    public function isWireless(): bool
    {
        return match ($this) {
            self::WIFI,
            self::BLUETOOTH,
            self::BLUETOOTH_LE,
            self::LORA,
            self::CELLULAR,
            self::ZIGBEE,
            self::THREAD,
            self::NFC => true,

            default => false,
        };
    }

    /**
     * Determines whether this technology represents a communication bus
     * or physical communication interface.
     */
    public function isPhysicalInterface(): bool
    {
        return match ($this) {
            self::UART,
            self::I2C,
            self::SPI,
            self::I2S,
            self::CAN,
            self::USB,
            self::ETHERNET,
            self::SDIO,
            self::HDMI,
            self::CSI,
            self::DSI,
            self::PCIE => true,

            default => false,
        };
    }
}
