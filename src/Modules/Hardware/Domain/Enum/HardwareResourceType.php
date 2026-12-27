<?php


declare(strict_types=1);

namespace App\Modules\Hardware\Domain\Enum;

/**
 * Defines the categories of resources that can be allocated on hardware.
 *
 * These categories cover both microcontrollers and Linux single-board
 * computers. A resource is not necessarily a physical GPIO pin.
 */
enum HardwareResourceType: string
{
    case GPIO_PIN = 'gpio_pin';
    case HARDWARE_INTERFACE = 'hardware_interface';
    case TIMER = 'timer';
    case DMA_CHANNEL = 'dma_channel';
    case INTERRUPT = 'interrupt';
    case ADC_CHANNEL = 'adc_channel';
    case DAC_CHANNEL = 'dac_channel';
    case PWM_CHANNEL = 'pwm_channel';
    case MEMORY_REGION = 'memory_region';
    case PROCESSOR_CORE = 'processor_core';
    case STORAGE_DEVICE = 'storage_device';
    case PERIPHERAL = 'peripheral';
    case CUSTOM = 'custom';

    /**
     * Returns a label suitable for administration and configuration screens.
     */
    public function label(): string
    {
        return match ($this) {
            self::GPIO_PIN => 'GPIO pin',
            self::HARDWARE_INTERFACE => 'Hardware interface',
            self::TIMER => 'Timer',
            self::DMA_CHANNEL => 'DMA channel',
            self::INTERRUPT => 'Interrupt',
            self::ADC_CHANNEL => 'ADC channel',
            self::DAC_CHANNEL => 'DAC channel',
            self::PWM_CHANNEL => 'PWM channel',
            self::MEMORY_REGION => 'Memory region',
            self::PROCESSOR_CORE => 'Processor core',
            self::STORAGE_DEVICE => 'Storage device',
            self::PERIPHERAL => 'Peripheral',
            self::CUSTOM => 'Custom resource',
        };
    }

    /**
     * Determines whether this resource normally represents an exclusive
     * hardware allocation.
     *
     * This is a default classification only. A particular resource can
     * override its sharing policy in its resource definition.
     */
    public function isNormallyExclusive(): bool
    {
        return in_array($this, [
            self::GPIO_PIN,
            self::TIMER,
            self::DMA_CHANNEL,
            self::ADC_CHANNEL,
            self::DAC_CHANNEL,
            self::PWM_CHANNEL,
            self::PROCESSOR_CORE,
            self::STORAGE_DEVICE,
        ], true);
    }
}
