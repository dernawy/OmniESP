<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Domain\Enum;

/**
 * Lists the electrical and functional capabilities supported by a pin.
 *
 * A pin can support several capabilities simultaneously.
 */
enum HardwarePinCapability: string
{
    case DIGITAL_INPUT = 'digital_input';
    case DIGITAL_OUTPUT = 'digital_output';
    case PWM = 'pwm';
    case ADC = 'adc';
    case DAC = 'dac';
    case INTERRUPT = 'interrupt';
    case TOUCH = 'touch';
    case OPEN_DRAIN = 'open_drain';
    case WAKE_UP = 'wake_up';
    case RTC = 'rtc';

    case UART_TX = 'uart_tx';
    case UART_RX = 'uart_rx';

    /**
     * Returns a human-readable capability label.
     */
    public function label(): string
    {
        return match ($this) {
            self::DIGITAL_INPUT => 'Digital input',
            self::DIGITAL_OUTPUT => 'Digital output',
            self::PWM => 'PWM',
            self::ADC => 'Analog input (ADC)',
            self::DAC => 'Analog output (DAC)',
            self::INTERRUPT => 'Interrupt',
            self::TOUCH => 'Touch sensor',
            self::OPEN_DRAIN => 'Open-drain',
            self::WAKE_UP => 'Wake-up',
            self::RTC => 'RTC capability',
            self::UART_TX => 'UART transmit (TX)',
            self::UART_RX => 'UART receive (RX)',
        };
    }
}
