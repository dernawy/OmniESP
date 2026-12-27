<?php


declare(strict_types=1);

namespace App\Modules\Hardware\Domain\Enum;

/**
 * Defines the communication or electrical connection used by a component.
 *
 * Physical interfaces and wireless connections are both represented.
 * Wireless connections must not be treated as GPIO pin assignments.
 */
enum HardwareConnectionType: string
{
    case GPIO = 'gpio';
    case UART = 'uart';
    case I2C = 'i2c';
    case SPI = 'spi';
    case I2S = 'i2s';
    case PWM = 'pwm';
    case ADC = 'adc';
    case DAC = 'dac';
    case CAN = 'can';
    case USB = 'usb';
    case ETHERNET = 'ethernet';
    case SDIO = 'sdio';
    case HDMI = 'hdmi';
    case CSI = 'csi';
    case DSI = 'dsi';
    case PCI_EXPRESS = 'pci_express';

    case WIFI = 'wifi';
    case BLUETOOTH = 'bluetooth';
    case BLE = 'ble';
    case LORA = 'lora';
    case CELLULAR = 'cellular';
    case ZIGBEE = 'zigbee';
    case THREAD = 'thread';
    case NFC = 'nfc';

    case CUSTOM = 'custom';

    /**
     * Returns a human-readable connection label.
     */
    public function label(): string
    {
        return match ($this) {
            self::GPIO => 'GPIO',
            self::UART => 'UART',
            self::I2C => 'I²C',
            self::SPI => 'SPI',
            self::I2S => 'I²S',
            self::PWM => 'PWM',
            self::ADC => 'ADC',
            self::DAC => 'DAC',
            self::CAN => 'CAN',
            self::USB => 'USB',
            self::ETHERNET => 'Ethernet',
            self::SDIO => 'SDIO',
            self::HDMI => 'HDMI',
            self::CSI => 'Camera Serial Interface',
            self::DSI => 'Display Serial Interface',
            self::PCI_EXPRESS => 'PCI Express',
            self::WIFI => 'Wi-Fi',
            self::BLUETOOTH => 'Bluetooth',
            self::BLE => 'Bluetooth Low Energy',
            self::LORA => 'LoRa',
            self::CELLULAR => 'Cellular',
            self::ZIGBEE => 'Zigbee',
            self::THREAD => 'Thread',
            self::NFC => 'NFC',
            self::CUSTOM => 'Custom connection',
        };
    }

    /**
     * Indicates whether the connection is wireless.
     *
     * Wireless connections do not require physical GPIO assignments.
     */
    public function isWireless(): bool
    {
        return in_array($this, [
            self::WIFI,
            self::BLUETOOTH,
            self::BLE,
            self::LORA,
            self::CELLULAR,
            self::ZIGBEE,
            self::THREAD,
            self::NFC,
        ], true);
    }

    /**
     * Indicates whether this connection type corresponds to a
     * HardwareInterfaceType enum case.
     */
    public function hasHardwareInterfaceType(): bool
    {
        return HardwareInterfaceType::tryFrom($this->value) !== null;
    }
}
