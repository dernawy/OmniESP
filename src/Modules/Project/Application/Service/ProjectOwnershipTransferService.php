<?php

declare(strict_types=1);

namespace App\Modules\Project\Application\Service;

use App\Modules\Project\Application\Contract\ProjectMemberReferenceValidatorInterface;
use App\Modules\Project\Application\Contract\ProjectTransactionInterface;
use App\Modules\Project\Domain\Entity\ProjectMember;
use App\Modules\Project\Domain\Enum\ProjectMemberRole;
use App\Modules\Project\Domain\Repository\ProjectMemberRepositoryInterface;
use App\Modules\Project\Domain\Repository\ProjectRepositoryInterface;
use DomainException;
use Symfony\Component\Uid\Uuid;

/**
 * Coordinates safe project ownership transfers.
 *
 * Only the current owner may transfer ownership. The previous owner becomes
 * an administrator, while any membership held by the new owner is revoked.
 */
final readonly class ProjectOwnershipTransferService
{
    /**
     * Creates the ownership transfer service.
     *
     * @param ProjectRepositoryInterface $projectRepository
     *        Repository used to retrieve and persist projects.
     * @param ProjectMemberRepositoryInterface $memberRepository
     *        Repository used to update membership records.
     * @param ProjectMemberReferenceValidatorInterface $userValidator
     *        Validator for eligible user accounts.
     * @param ProjectTransactionInterface $transaction
     *        Transaction boundary for atomic ownership transfer.
     */
    public function __construct(private ProjectRepositoryInterface $projectRepository, private ProjectMemberRepositoryInterface $memberRepository, private ProjectMemberReferenceValidatorInterface $userValidator, private ProjectTransactionInterface $transaction,) {
    }

    /**
     * Transfers project ownership to another eligible user.
     *
     * The previous owner becomes an active project administrator.
     * Any active membership belonging to the new owner is revoked.
     *
     * @param string $projectId
     * @param string $currentOwnerId
     * @param string $newOwnerId
     *
     * @return string The normalized identifier of the previous owner.
     *
     * @throws DomainException If an identifier is invalid, the project does not
     *                         exist, the actor is not the owner, or the transfer
     *                         cannot be completed.
     */
    public function transferOwnership(string $projectId, string $currentOwnerId, string $newOwnerId): string {

        $currentOwnerId = strtolower(trim($currentOwnerId));
        $newOwnerId = strtolower(trim($newOwnerId));

        if (!Uuid::isValid($currentOwnerId) || !Uuid::isValid($newOwnerId)) {
            throw new DomainException('The supplied user identifier is invalid.');
        }

        if ($currentOwnerId === $newOwnerId) {
            throw new DomainException('The new owner must be different from the current owner.');
        }

        return $this->transaction->transactional(function () use ($projectId, $currentOwnerId, $newOwnerId): string {

                $project = $this->projectRepository->findById($projectId);

                if ($project === null) {
                    throw new DomainException('The requested project does not exist.');
                }

                if (strtolower($project->getOwnerId()) !== $currentOwnerId) {
                    throw new DomainException('Only the current project owner can transfer ownership.');
                }

                $this->userValidator->assertEligibleForProjectMembership($newOwnerId);

                $newOwnerMembership = $this->memberRepository->findByProjectAndUser($projectId, $newOwnerId);

                if ($newOwnerMembership !== null && $newOwnerMembership->isActive()) {
                    $newOwnerMembership->revoke();
                    $this->memberRepository->save($newOwnerMembership);
                }

                // Transfer ownership before creating the former owner's membership.
                // ProjectMember correctly prevents the current owner from being
                // registered as a regular project member.
                $project->transferOwnershipTo($newOwnerId);
                $this->projectRepository->save($project);

                $formerOwnerMembership = $this->memberRepository->findByProjectAndUser($projectId, $currentOwnerId);

                if ($formerOwnerMembership === null) {
                    $formerOwnerMembership = new ProjectMember($project, $currentOwnerId, ProjectMemberRole::ADMIN);
                }
                else
                {
                    if (!$formerOwnerMembership->isActive()) {
                        $formerOwnerMembership->reactivate();
                    }

                    $formerOwnerMembership->changeRole(ProjectMemberRole::ADMIN);
                }

                $this->memberRepository->save($formerOwnerMembership);

                return $currentOwnerId;
            }
        );
    }

    /**
     * Normalizes and validates a UUID.
     *
     * @param string $id Identifier to validate.
     *
     * @return string Normalized UUID.
     *
     * @throws DomainException If the identifier is invalid.
     */
    private function normalizeUuid(string $id): string
    {
        $normalized = strtolower(trim($id));

        if (!Uuid::isValid($normalized)) {
            throw new DomainException('The supplied user identifier is invalid.');
        }

        return $normalized;
    }
}
