<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Domain\Service;

use App\Modules\Hardware\Domain\Entity\HardwareResourceAllocation;
use App\Modules\Hardware\Domain\Enum\HardwareResourceAllocationStatus;
use App\Modules\Hardware\Domain\Enum\HardwareResourceSharingPolicy;
use App\Modules\Hardware\Domain\Enum\HardwareSupportLevel;
use App\Modules\Hardware\Domain\Enum\HardwareValidationLevel;
use App\Modules\Hardware\Domain\Enum\HardwareValidationMoment;
use App\Modules\Hardware\Domain\Enum\HardwareValidationSeverity;
use App\Modules\Hardware\Domain\ValueObject\HardwareCompatibilityContext;
use App\Modules\Hardware\Domain\ValueObject\HardwareComponentSelection;
use App\Modules\Hardware\Domain\ValueObject\HardwarePinSelection;
use App\Modules\Hardware\Domain\ValueObject\HardwareValidationIssue;
use App\Modules\Hardware\Domain\ValueObject\HardwareValidationResult;

/**
 * Validates whether a selected board and its hardware configuration are
 * compatible with one another.
 *
 * This service contains no database queries and does not modify entities.
 * It can therefore be reused during wizard navigation, before firmware
 * generation, and before a firmware build.
 *
 * Project-specific data is supplied through HardwareCompatibilityContext.
 * This avoids a dependency from Hardware to Project.
 */
final class HardwareCompatibilityValidator
{
    /**
     * Runs all six hardware compatibility validation layers.
     */
    public function validate(HardwareCompatibilityContext $context, HardwareValidationMoment $moment,): HardwareValidationResult {

        $issues = [];

        $this->validatePlatform($context, $issues);
        $this->validateComponents($context, $issues);
        $this->validateInterfaces($context, $issues);
        $this->validatePins($context, $issues);
        $this->validateElectricalCompatibility($context, $issues);
        $this->validateResources($context, $issues);

        return new HardwareValidationResult($moment, $issues);
    }

    /**
     * Checks that the selected hardware model and its parent catalogue
     * records are active and suitable for configuration.
     *
     * @param list<HardwareValidationIssue> $issues
     */
    private function validatePlatform(HardwareCompatibilityContext $context, array &$issues,): void {

        $model = $context->getHardwareModel();

        if (!$model->isActive()) {
            $issues[] = $this->issue(
                'hardware.model.inactive',
                HardwareValidationLevel::PLATFORM,
                HardwareValidationSeverity::ERROR,
                'The selected hardware model is inactive.',
                'Select an active hardware model from the hardware catalogue.',
            );
        }

        if (!$model->getManufacturer()->isActive()) {
            $issues[] = $this->issue(
                'hardware.manufacturer.inactive',
                HardwareValidationLevel::PLATFORM,
                HardwareValidationSeverity::ERROR,
                'The manufacturer of the selected model is inactive.',
                'Select a model from an active manufacturer.',
            );
        }

        if (!$model->getFamily()->isActive()) {
            $issues[] = $this->issue(
                'hardware.family.inactive',
                HardwareValidationLevel::PLATFORM,
                HardwareValidationSeverity::ERROR,
                'The hardware family of the selected model is inactive.',
                'Select a model belonging to an active hardware family.',
            );
        }

        if ($model->getSupportLevel() === HardwareSupportLevel::EXPERIMENTAL) {
            $issues[] = $this->issue(
                'hardware.model.experimental',
                HardwareValidationLevel::PLATFORM,
                HardwareValidationSeverity::WARNING,
                'The selected hardware model is experimental.',
                'Review its documentation and verify its compatibility before generating firmware.',
            );
        }
    }

    /**
     * Checks selected component connections and verifies that each selected
     * component is active and compatible with the selected board.
     *
     * @param list<HardwareValidationIssue> $issues
     */
    private function validateComponents(HardwareCompatibilityContext $context, array &$issues,): void {

        $model = $context->getHardwareModel();
        $knownConsumers = [];

        foreach ($context->getComponentSelections() as $selection) {
            $consumerReference = $selection->getConsumerReference();
            $connection = $selection->getConnection();
            $component = $connection->getComponent();

            if (isset($knownConsumers[$consumerReference])) {
                $issues[] = $this->issue(
                    'hardware.component.duplicate_consumer',
                    HardwareValidationLevel::COMPONENT,
                    HardwareValidationSeverity::ERROR,
                    'A component consumer reference is used more than once.',
                    'Give every selected component instance a unique consumer reference.',
                    ['consumerReference' => $consumerReference],
                );
            }

            $knownConsumers[$consumerReference] = true;

            if (!$component->isActive()) {
                $issues[] = $this->issue(
                    'hardware.component.inactive',
                    HardwareValidationLevel::COMPONENT,
                    HardwareValidationSeverity::ERROR,
                    'A selected hardware component is inactive.',
                    'Remove the inactive component or select an active catalogue component.',
                    ['consumerReference' => $consumerReference],
                );
            }

            if (!$connection->isActive()) {
                $issues[] = $this->issue(
                    'hardware.connection.inactive',
                    HardwareValidationLevel::INTERFACE,
                    HardwareValidationSeverity::ERROR,
                    'A selected component connection is inactive.',
                    'Choose an active connection profile for this component.',
                    ['consumerReference' => $consumerReference],
                );
            }

            if ($connection->getHardwareModel() !== $model) {
                $issues[] = $this->issue(
                    'hardware.connection.wrong_model',
                    HardwareValidationLevel::COMPONENT,
                    HardwareValidationSeverity::ERROR,
                    'A selected component connection belongs to a different hardware model.',
                    'Select a connection profile defined for the currently selected board.',
                    ['consumerReference' => $consumerReference],
                );
            }
        }
    }

    /**
     * Checks interface availability and ensures that connections which use
     * a physical interface reference an active interface on the selected
     * hardware model.
     *
     * Wireless connections, such as Bluetooth speakers, do not require
     * physical pin assignments.
     *
     * @param list<HardwareValidationIssue> $issues
     */
    private function validateInterfaces(HardwareCompatibilityContext $context, array &$issues,): void {

        $model = $context->getHardwareModel();

        foreach ($context->getComponentSelections() as $selection) {

            $connection = $selection->getConnection();
            $interface = $connection->getInterface();

            if ($interface === null) {
                continue;
            }

            if (!$interface->isActive()) {
                $issues[] = $this->issue(
                    'hardware.interface.inactive',
                    HardwareValidationLevel::INTERFACE,
                    HardwareValidationSeverity::ERROR,
                    'A selected connection uses an inactive hardware interface.',
                    'Choose an active interface or another connection profile.',
                    ['consumerReference' => $selection->getConsumerReference()],
                );
            }

            if ($interface->getHardwareModel() !== $model) {
                $issues[] = $this->issue(
                    'hardware.interface.wrong_model',
                    HardwareValidationLevel::INTERFACE,
                    HardwareValidationSeverity::ERROR,
                    'A selected interface does not belong to the selected hardware model.',
                    'Choose an interface provided by the selected board.',
                    ['consumerReference' => $selection->getConsumerReference()],
                );
            }
        }
    }

    /**
     * Checks physical pin assignments against the selected connection
     * profiles. Every required signal must have exactly one pin assignment.
     *
     * @param list<HardwareValidationIssue> $issues
     */
    private function validatePins(HardwareCompatibilityContext $context, array &$issues): void
    {
        $model = $context->getHardwareModel();

        /**
         * A consumer reference must identify exactly one component selection.
         *
         * @var array<string, int> $consumerCounts
         */
        $consumerCounts = [];

        foreach ($context->getComponentSelections() as $selection) {

            $consumerReference = $selection->getConsumerReference();

            $consumerCounts[$consumerReference] = ($consumerCounts[$consumerReference] ?? 0) + 1;
        }

        /**
         * Only unambiguous consumer references are included.
         *
         * @var array<string, HardwareComponentSelection> $selectionsByConsumer
         */
        $selectionsByConsumer = [];

        foreach ($context->getComponentSelections() as $selection) {

            $consumerReference = $selection->getConsumerReference();

            if ($consumerCounts[$consumerReference] !== 1) {
                continue;
            }

            $selectionsByConsumer[$consumerReference] = $selection;
        }

        /**
         * @var array<string, array<string, int>> $assignedSignals
         */
        $assignedSignals = [];

        /**
         * Tracks physical pins independently of their consumer and signal.
         *
         * @var array<string, array{
         *     consumerReference: string,
         *     signalName: string
         * }> $physicalPinAssignments
         */
        $physicalPinAssignments = [];

        /**
         * Prevents duplicate boot-strapping warnings for the same pin.
         *
         * @var array<string, true> $reportedBootStrappingPins
         */
        $reportedBootStrappingPins = [];

        /**
         * Prevents repeating the ambiguity issue for every pin selection.
         *
         * @var array<string, true> $reportedAmbiguousConsumers
         */
        $reportedAmbiguousConsumers = [];

        foreach ($context->getPinSelections() as $pinSelection) {

            $consumerReference = $pinSelection->getConsumerReference();
            $signalName = $pinSelection->getSignalName();
            $pin = $pinSelection->getPin();

            if (($consumerCounts[$consumerReference] ?? 0) === 0) {

                $issues[] = $this->issue(
                    'hardware.pin.unknown_consumer',
                    HardwareValidationLevel::PIN,
                    HardwareValidationSeverity::ERROR,
                    'A pin assignment refers to an unknown component selection.',
                    'Select the component before assigning its physical pins.',
                    ['consumerReference' => $consumerReference,],
                );

                continue;
            }

            if ($consumerCounts[$consumerReference] > 1) {

                if (!isset($reportedAmbiguousConsumers[$consumerReference])) {
                    $issues[] = $this->issue(
                        'hardware.pin.ambiguous_consumer',
                        HardwareValidationLevel::PIN,
                        HardwareValidationSeverity::ERROR,
                        'A pin assignment refers to a consumer reference used by multiple component selections.',
                        'Give every selected component instance a unique consumer reference before assigning pins.',
                        ['consumerReference' => $consumerReference, 'selectionCount' => $consumerCounts[$consumerReference],],
                    );

                    $reportedAmbiguousConsumers[$consumerReference] = true;
                }

                continue;
            }

            $connection = $selectionsByConsumer[$consumerReference]->getConnection();

            if (!$connection->requiresPhysicalPins()) {
                $issues[] = $this->issue(
                    'hardware.pin.unexpected_assignment',
                    HardwareValidationLevel::PIN,
                    HardwareValidationSeverity::ERROR,
                    'A pin assignment was provided for a connection that does not use physical pins.',
                    'Remove this pin assignment. Wireless connections do not use GPIO pin assignments.',
                    ['consumerReference' => $consumerReference,],
                );

                continue;
            }

            if (!in_array($signalName, $connection->getSignals(), true)) {
                $issues[] = $this->issue(
                    'hardware.pin.unknown_signal',
                    HardwareValidationLevel::PIN,
                    HardwareValidationSeverity::ERROR,
                    'A pin assignment uses a signal that is not defined by its connection profile.',
                    'Use one of the signals defined by the selected connection profile.',
                    ['consumerReference' => $consumerReference, 'signalName' => $signalName,],
                );

                continue;
            }

            $assignedSignals[$consumerReference][$signalName] = ($assignedSignals[$consumerReference][$signalName] ?? 0) + 1;

            /*
             * A physical pin can only be assigned once in the current
             * hardware configuration, regardless of consumer or signal.
             */
            $physicalPinId = (string) $pin->getId();

            if (isset($physicalPinAssignments[$physicalPinId])) {

                $previousAssignment = $physicalPinAssignments[$physicalPinId];

                $issues[] = $this->issue(
                    'hardware.pin.physical_pin_conflict',
                    HardwareValidationLevel::PIN,
                    HardwareValidationSeverity::ERROR,
                    'The same physical pin is assigned to more than one signal.',
                    'Assign a different physical pin to each signal.',
                    [
                        'pinIdentifier' => $pin->getIdentifier(),
                        'consumerReference' => $consumerReference,
                        'signalName' => $signalName,
                        'previousConsumerReference' => $previousAssignment['consumerReference'],
                        'previousSignalName' => $previousAssignment['signalName'],
                    ],
                );
            }
            else {

                $physicalPinAssignments[$physicalPinId] = ['consumerReference' => $consumerReference, 'signalName' => $signalName,];
            }

            if ($pin->getHardwareModel() !== $model) {

                $issues[] = $this->issue(
                    'hardware.pin.wrong_model',
                    HardwareValidationLevel::PIN,
                    HardwareValidationSeverity::ERROR,
                    'A selected pin does not belong to the selected hardware model.',
                    'Choose a pin from the currently selected board.',
                    [
                        'consumerReference' => $consumerReference,
                        'signalName' => $signalName,
                        'pinIdentifier' => $pin->getIdentifier(),
                    ],
                );

                continue;
            }

            if (!$pin->isActive()) {

                $issues[] = $this->issue(
                    'hardware.pin.inactive',
                    HardwareValidationLevel::PIN,
                    HardwareValidationSeverity::ERROR,
                    'A selected physical pin is inactive.',
                    'Choose an active pin supported by the selected board.',
                    [
                        'consumerReference' => $consumerReference,
                        'signalName' => $signalName,
                        'pinIdentifier' => $pin->getIdentifier(),
                    ],
                );
            }

            if ($pin->isReserved()) {

                $issues[] = $this->issue(
                    'hardware.pin.reserved',
                    HardwareValidationLevel::PIN,
                    HardwareValidationSeverity::ERROR,
                    'A selected physical pin is reserved and cannot be assigned.',
                    'Choose another available pin.',
                    [
                        'consumerReference' => $consumerReference,
                        'signalName' => $signalName,
                        'pinIdentifier' => $pin->getIdentifier(),
                    ],
                );
            }

            if (!$pin->canCarrySignal()) {

                $issues[] = $this->issue(
                    'hardware.pin.not_signal_capable',
                    HardwareValidationLevel::PIN,
                    HardwareValidationSeverity::ERROR,
                    'A selected pin cannot carry the requested hardware signal.',
                    'Choose a signal-capable GPIO pin.',
                    [
                        'consumerReference' => $consumerReference,
                        'signalName' => $signalName,
                        'pinIdentifier' => $pin->getIdentifier(),
                    ],
                );
            }

            if ($pin->isBootStrapping() && !isset($reportedBootStrappingPins[$physicalPinId])) {

                $issues[] = $this->issue(
                    'hardware.pin.boot_strapping',
                    HardwareValidationLevel::PIN,
                    HardwareValidationSeverity::WARNING,
                    'A boot-strapping pin is assigned to a component signal.',
                    'Verify the connected circuit does not interfere with the required boot configuration of the board.',
                    [
                        'consumerReference' => $consumerReference,
                        'signalName' => $signalName,
                        'pinIdentifier' => $pin->getIdentifier(),
                    ],
                );

                $reportedBootStrappingPins[$physicalPinId] = true;
            }
        }

        /*
         * Verify that every required signal has exactly one assignment.
         *
         * Consumers with duplicate references are skipped here because their
         * assignments are ambiguous and have already produced a blocking issue.
         */
        foreach ($context->getComponentSelections() as $selection) {
            $connection = $selection->getConnection();
            $consumerReference = $selection->getConsumerReference();

            if (!$connection->requiresPhysicalPins()) {
                continue;
            }

            if (($consumerCounts[$consumerReference] ?? 0) > 1) {
                continue;
            }

            foreach ($connection->getSignals() as $requiredSignal) {

                $assignmentCount = $assignedSignals[$consumerReference][$requiredSignal] ?? 0;

                if ($assignmentCount === 0) {

                    $issues[] = $this->issue(
                        'hardware.pin.missing_assignment',
                        HardwareValidationLevel::PIN,
                        HardwareValidationSeverity::ERROR,
                        sprintf(
                            'The required signal "%s" has no pin assignment.',
                            $requiredSignal,
                        ),
                        'Assign an available physical pin to this signal.',
                        [
                            'consumerReference' => $consumerReference,
                            'signalName' => $requiredSignal,
                        ],
                    );
                }
                elseif ($assignmentCount > 1) {
                    $issues[] = $this->issue(
                        'hardware.pin.duplicate_assignment',
                        HardwareValidationLevel::PIN,
                        HardwareValidationSeverity::ERROR,
                        sprintf(
                            'The signal "%s" has more than one pin assignment.',
                            $requiredSignal,
                        ),
                        'Assign exactly one physical pin to each connection signal.',
                        [
                            'consumerReference' => $consumerReference,
                            'signalName' => $requiredSignal,
                            'assignmentCount' => $assignmentCount,
                        ],
                    );
                }
            }
        }
    }

    /**
     * Checks the electrical voltage requirement supplied for each pin
     * assignment against that pin's configured maximum voltage.
     *
     * This check deliberately uses millivolts throughout to avoid floating
     * point precision problems.
     *
     * @param list<HardwareValidationIssue> $issues
     */
    private function validateElectricalCompatibility(HardwareCompatibilityContext $context, array &$issues,): void {

        foreach ($context->getPinSelections() as $selection) {
            $requiredVoltage = $selection->getRequiredVoltageMillivolts();
            $maximumVoltage = $selection->getPin()->getMaximumVoltageMillivolts();

            if ($requiredVoltage === null || $maximumVoltage === null) {
                continue;
            }

            if ($requiredVoltage > $maximumVoltage) {
                $issues[] = $this->issue(
                    'hardware.electrical.pin_voltage_exceeded',
                    HardwareValidationLevel::ELECTRICAL,
                    HardwareValidationSeverity::ERROR,
                    'The required signal voltage exceeds the selected pin voltage limit.',
                    'Choose a compatible pin or add an appropriate level-shifting circuit.',
                    [
                        'signalName' => $selection->getSignalName(),
                        'requiredVoltageMillivolts' => $requiredVoltage,
                        'maximumVoltageMillivolts' => $maximumVoltage,
                    ],
                );
            }
        }
    }

    /**
     * Checks resource allocations for the current project.
     *
     * Allocated and proposed requests are considered when detecting
     * conflicts. Released and rejected allocations do not reserve resources.
     *
     * @param list<HardwareValidationIssue> $issues
     */
    private function validateResources(HardwareCompatibilityContext $context, array &$issues,): void {

        $model = $context->getHardwareModel();
        $projectReference = $context->getProjectReference();

        /** @var array<string, list<HardwareResourceAllocation>> $allocationsByResource */
        $allocationsByResource = [];

        foreach ($context->getResourceAllocations() as $allocation) {

            $resource = $allocation->getResource();
            $status = $allocation->getStatus();

            if ($status !== HardwareResourceAllocationStatus::ALLOCATED && $status !== HardwareResourceAllocationStatus::PROPOSED) {
                continue;
            }

            if ($allocation->getProjectReference() !== $projectReference) {
                $issues[] = $this->issue(
                    'hardware.resource.wrong_project',
                    HardwareValidationLevel::RESOURCE,
                    HardwareValidationSeverity::ERROR,
                    'A resource allocation belongs to a different project.',
                    'Only include allocations belonging to the project being validated.',
                );

                continue;
            }

            if (!$resource->isActive()) {
                $issues[] = $this->issue(
                    'hardware.resource.inactive',
                    HardwareValidationLevel::RESOURCE,
                    HardwareValidationSeverity::ERROR,
                    'A requested hardware resource is inactive.',
                    'Choose an active hardware resource.',
                    ['resourceCode' => $resource->getCode()],
                );

                continue;
            }

            if ($resource->getHardwareModel() !== $model) {
                $issues[] = $this->issue(
                    'hardware.resource.wrong_model',
                    HardwareValidationLevel::RESOURCE,
                    HardwareValidationSeverity::ERROR,
                    'A requested resource does not belong to the selected hardware model.',
                    'Choose a resource provided by the selected board.',
                    ['resourceCode' => $resource->getCode()],
                );

                continue;
            }

            $resourceKey = (string) $resource->getId();
            $allocationsByResource[$resourceKey][] = $allocation;
        }

        foreach ($allocationsByResource as $allocations) {
            $this->validateResourceGroup($allocations, $issues);
        }
    }

    /**
     * Detects conflicts among the active and proposed allocations of one
     * resource. The actual allocation operation must still be protected by
     * a database transaction and appropriate locking.
     *
     * @param list<HardwareResourceAllocation> $allocations
     * @param list<HardwareValidationIssue> $issues
     */
    private function validateResourceGroup(array $allocations, array &$issues,): void {

        if ($allocations === []) {
            return;
        }

        $resource = $allocations[0]->getResource();
        $policy = $resource->getSharingPolicy();

        if ($policy === HardwareResourceSharingPolicy::NON_EXCLUSIVE) {
            return;
        }

        if ($policy === HardwareResourceSharingPolicy::EXCLUSIVE) {
            if (count($allocations) > 1) {
                $issues[] = $this->issue(
                    'hardware.resource.exclusive_conflict',
                    HardwareValidationLevel::RESOURCE,
                    HardwareValidationSeverity::ERROR,
                    'An exclusive hardware resource has multiple allocations.',
                    'Release the conflicting allocation or select another resource.',
                    ['resourceCode' => $resource->getCode()],
                );
            }

            return;
        }

        if ($policy === HardwareResourceSharingPolicy::SHARED_COMPATIBLE) {
            $sharingKeys = [];

            foreach ($allocations as $allocation) {
                $sharingKey = $allocation->getSharingKey();

                if ($sharingKey === null || trim($sharingKey) === '') {
                    $issues[] = $this->issue(
                        'hardware.resource.sharing_key_required',
                        HardwareValidationLevel::RESOURCE,
                        HardwareValidationSeverity::ERROR,
                        'A shared resource allocation requires a sharing key.',
                        'Use a common sharing key for consumers that can safely share this resource.',
                        ['resourceCode' => $resource->getCode()],
                    );

                    return;
                }

                $sharingKeys[$sharingKey] = true;
            }

            if (count($sharingKeys) > 1) {
                $issues[] = $this->issue(
                    'hardware.resource.sharing_conflict',
                    HardwareValidationLevel::RESOURCE,
                    HardwareValidationSeverity::ERROR,
                    'The resource allocations use incompatible sharing keys.',
                    'Use one compatible sharing configuration or select another resource.',
                    ['resourceCode' => $resource->getCode()],
                );
            }

            return;
        }

        if ($policy === HardwareResourceSharingPolicy::CAPACITY_LIMITED) {

            $requestedCapacity = array_sum(array_map(static fn (HardwareResourceAllocation $allocation): int => $allocation->getQuantity(), $allocations,));

            if ($requestedCapacity > $resource->getCapacity()) {
                $issues[] = $this->issue(
                    'hardware.resource.capacity_exceeded',
                    HardwareValidationLevel::RESOURCE,
                    HardwareValidationSeverity::ERROR,
                    'The requested allocations exceed the resource capacity.',
                    'Reduce the requested quantity or select a resource with sufficient capacity.',
                    [
                        'resourceCode' => $resource->getCode(),
                        'requestedCapacity' => $requestedCapacity,
                        'availableCapacity' => $resource->getCapacity(),
                    ],
                );
            }
        }
    }

    /**
     * Creates a consistently structured validation issue.
     *
     * @param array<string, scalar|null> $context
     */
    private function issue(string $code, HardwareValidationLevel $level, HardwareValidationSeverity $severity, string $message, ?string $suggestion = null, array $context = [],): HardwareValidationIssue {
        return new HardwareValidationIssue(code: $code, level: $level, severity: $severity, message: $message, suggestion: $suggestion, context: $context,);
    }
}
