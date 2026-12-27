<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Domain\Enum;

/**
 * Defines the types of hardware interfaces that a hardware model may expose.
 *
 * This enum describes interface capabilities, not project allocations.
 */
enum HardwareInterfaceType: string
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
    case PCNT = 'pcnt';
    case RMT = 'rmt';
    case JTAG = 'jtag';
    case SWD = 'swd';
    case HDMI = 'hdmi';
    case CSI = 'csi';
    case DSI = 'dsi';
    case PCI_EXPRESS = 'pci_express';

    /**
     * Returns a human-readable label.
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
            self::PCNT => 'Pulse counter',
            self::RMT => 'Remote control peripheral',
            self::JTAG => 'JTAG',
            self::SWD => 'Serial Wire Debug',
            self::HDMI => 'HDMI',
            self::CSI => 'Camera Serial Interface',
            self::DSI => 'Display Serial Interface',
            self::PCI_EXPRESS => 'PCI Express',
        };
    }
}
