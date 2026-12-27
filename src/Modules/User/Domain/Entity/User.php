<?php
declare(strict_types=1);

namespace App\Modules\User\Domain\Entity;

use App\Modules\User\Domain\Enum\UserStatus;
use DateTimeImmutable;
use Symfony\Component\Security\Core\User\EquatableInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/**
* Represents a user account within the OmniESP platform.
*
* This entity belongs to the User module and is responsible for
* maintaining the user's identity, profile, credentials, roles,
* account status and lifecycle timestamps.
*
* Account creation workflows, email verification, password setup,
* password recovery and authentication orchestration are handled
* by application services and other dedicated modules.
*
* The user identifier is a UUID v4 stored as a 36-character GUID.
*
* Security responsibilities:
* - Implements Symfony's UserInterface.
* - Implements PasswordAuthenticatedUserInterface.
* - Uses the email address as the canonical security identifier.
* - Provides account status information for authentication checks.
*
* Project membership and project permissions are deliberately
* not stored in this entity. They belong to the Project module.
*/
#[ORM\Entity]
#[ORM\Table(name: 'users')]
#[ORM\HasLifecycleCallbacks]
class User implements UserInterface, PasswordAuthenticatedUserInterface, EquatableInterface
{
    /**
    * Unique user identifier.
    *
    * UUID v4 is generated when the entity is instantiated.
    * It is stored as a 36-character GUID in the database.
    */
    #[ORM\Id]
    #[ORM\Column(type: 'guid', length: 36)]
    private string $id;

    /**
    * User's first name.
    *
    * Required profile information.
    */
    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    private string $firstName;

    /**
    * User's last name.
    *
    * Required profile information.
    */
    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    private string $lastName;

    /**
    * Unique username used as an alternative login identifier.
    *
    * Values are normalized to lowercase before persistence.
    */
    #[ORM\Column(length: 50, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(min: 3, max: 50)]
    #[Assert\Regex(pattern: '/^[a-z0-9_-]+$/', message: 'The username may contain only lowercase letters, numbers, underscores and hyphens.')]
    private string $username;

    /**
    * Unique email address and canonical security identifier.
    *
    * Values are trimmed and normalized to lowercase.
    */
    #[ORM\Column(length: 180, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Email]
    #[Assert\Length(max: 180)]
    private string $email;

    /**
     * New email address awaiting ownership verification.
     *
     * This value must never be used as the user's login identifier
     * until the verification process has completed successfully.
     */
    #[ORM\Column(length: 180, unique: true, nullable: true)]
    private ?string $pendingEmail = null;

    /**
    * Encoded password hash.
    *
    * This field is nullable because administrator-created accounts
    * may exist before the user completes password setup.
    *
    * Plain-text passwords must never be stored in this property.
    */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $password = null;

    /**
    * Global Symfony security roles assigned to the user.
    *
    * Project-specific permissions are managed independently
    * by the Project module.
    *
    * ROLE_USER is supplied by getRoles() when it is not explicitly
    * present in this stored array.
    *
    * @var list<string>
        */
    #[ORM\Column(type: 'json')]
    private array $roles = [];

    /**
    * Current account lifecycle status.
    *
    * Only ACTIVE accounts are permitted to authenticate.
    */
    #[ORM\Column(length: 30, enumType: UserStatus::class)]
    private UserStatus $status = UserStatus::PENDING_VERIFICATION;

    /**
    * Date and time when the user's email address was verified.
    *
    * Null means that email verification has not been completed.
    */
    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $emailVerifiedAt = null;

    /**
    * Account creation timestamp.
    */
    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    /**
    * Timestamp of the most recent entity modification.
    */
    #[ORM\Column]
    private DateTimeImmutable $updatedAt;

    /**
    * Timestamp of the user's most recent successful login.
    */
    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $lastLoginAt = null;

    /**
     * Version used to invalidate previously authenticated sessions.
     *
     * Incrementing this value makes existing serialized security users
     * unequal to the freshly loaded database user.
     */
    #[ORM\Column(options: ['default' => 1])]
    private int $securityVersion = 1;

    /**
    * Creates a new user entity.
    *
    * A UUID v4 is generated automatically.
    *
    * The default account status is PENDING_VERIFICATION,
    * which corresponds to the public registration workflow.
    *
    * Administrator-created account workflows must explicitly
    * provide PENDING_ACTIVATION when appropriate.
    *
    * @param string $firstName User's first name.
    * @param string $lastName User's last name.
    * @param string $username Unique username.
    * @param string $email Unique email address.
    * @param UserStatus $status Initial account status.
    */
    public function __construct(string $firstName, string $lastName, string $username, string $email, UserStatus $status = UserStatus::PENDING_VERIFICATION) {
        $this->id = Uuid::v4()->toRfc4122();

        $this->setFirstName($firstName);
        $this->setLastName($lastName);
        $this->setUsername($username);
        $this->setEmail($email);

        $this->status = $status;

        $now = new DateTimeImmutable();

        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    /**
    * Returns the UUID identifier of the user.
    *
    * @return string UUID in RFC 4122 textual representation.
    */
    public function getId(): string
    {
        return $this->id;
    }

    /**
    * Returns the user's first name.
    *
    * @return string First name.
    */
    public function getFirstName(): string
    {
        return $this->firstName;
    }

    /**
    * Updates the user's first name.
    *
    * Leading and trailing whitespace is removed.
    *
    * @param string $firstName New first name.
    *
    * @return self Current entity instance.
    */
    public function setFirstName(string $firstName): self
    {
        $this->firstName = trim($firstName);

        return $this;
    }

    /**
    * Returns the user's last name.
    *
    * @return string Last name.
    */
    public function getLastName(): string
    {
        return $this->lastName;
    }

    /**
    * Updates the user's last name.
    *
    * Leading and trailing whitespace is removed.
    *
    * @param string $lastName New last name.
    *
    * @return self Current entity instance.
    */
    public function setLastName(string $lastName): self
    {
        $this->lastName = trim($lastName);

        return $this;
    }

    /**
    * Returns the user's normalized username.
    *
    * @return string Lowercase username.
    */
    public function getUsername(): string
    {
        return $this->username;
    }

    /**
    * Updates the user's username.
    *
    * Usernames are trimmed and converted to lowercase.
    * The Validator component checks the permitted characters
    * and length constraints.
    *
    * Availability and uniqueness must also be checked by
    * the appropriate application service and database constraint.
    *
    * @param string $username New username.
    *
    * @return self Current entity instance.
    */
    public function setUsername(string $username): self
    {
        $this->username = strtolower(trim($username));

        return $this;
    }

    /**
    * Returns the user's normalized email address.
    *
    * @return string Lowercase email address.
    */
    public function getEmail(): string
    {
        return $this->email;
    }

    /**
    * Updates the user's email address.
    *
    * The value is trimmed and converted to lowercase.
    *
    * This method does not mark the new email address as verified.
    * Email change workflows must handle verification separately.
    *
    * @param string $email New email address.
    *
    * @return self Current entity instance.
    */
    public function setEmail(string $email): self
    {
        $this->email = mb_strtolower(trim($email));

        return $this;
    }

    /**
     * Returns the pending email address.
     *
     * A null value indicates that no email change is currently pending.
     */
    public function getPendingEmail(): ?string
    {
        return $this->pendingEmail;
    }

    /**
     * Stores a new email address awaiting verification.
     *
     * The address is normalized before being stored.
     * The existing verified email address remains unchanged.
     *
     * @param string $email The proposed new email address.
     */
    public function setPendingEmail(string $email): void
    {
        $normalizedEmail = mb_strtolower(trim($email));

        if (!filter_var($normalizedEmail, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('The pending email address is invalid.');
        }

        if ($normalizedEmail === $this->email) {
            throw new InvalidArgumentException('The pending email address must differ from the current email.');
        }

        $this->pendingEmail = $normalizedEmail;
    }

    /**
     * Confirms the pending email address and makes it the user's official
     * email address.
     *
     * The pending address must have been validated and verified through
     * the email-change verification workflow.
     *
     * Existing authenticated sessions are invalidated because the user's
     * login identifier has changed.
     */
    public function confirmPendingEmail(): void
    {
        if ($this->pendingEmail === null) {
            throw new InvalidArgumentException('There is no pending email address to confirm.');
        }

        $this->email = $this->pendingEmail;
        $this->pendingEmail = null;
        $this->emailVerifiedAt = new DateTimeImmutable();

        $this->invalidateSecuritySessions();
    }

    /**
     * Cancels the pending email-address change.
     *
     * The existing verified email address is not modified.
     */
    public function cancelPendingEmailChange(): void
    {
        $this->pendingEmail = null;
    }

    /**
    * Returns the encoded password hash.
    *
    * @return string|null Password hash, or null if password setup
    *                     has not yet been completed.
    */
    public function getPassword(): ?string
    {
        return $this->password;
    }

    /**
     * Updates the user's password hash.
     *
     * Invalidates existing authenticated sessions because a password change
     * is a security-sensitive account operation.
     *
     * The supplied value must already be hashed by the application service.
     */
    public function setPassword(?string $password): void
    {
        if ($this->password === $password) {
            return;
        }

        $this->password = $password;
        $this->invalidateSecuritySessions();
    }

    /**
    * Returns the user's global security roles.
    *
    * ROLE_USER is always included as the baseline role.
    * Additional roles are stored in the database.
    *
    * Project permissions are not included here.
    *
    * @return list<string> Unique global security roles.
    */
    public function getRoles(): array
    {
        $roles = $this->roles;

        $roles[] = 'ROLE_USER';

        return array_values(array_unique($roles));
    }

    /**
     * Sets non-privileged application roles.
     *
     * Administrator privileges must exclusively be managed through
     * setAdministratorPrivilege() and UserRoleManagementService.
     *
     * Super-administrator privileges require a separate controlled
     * provisioning procedure.
     *
     * @param array $roles Roles to assign.
     *
     * @return self Current entity instance.
     *
     * @throws InvalidArgumentException When a privileged or invalid role
     *                                  is supplied.
     */
    public function setRoles(array $roles): self
    {
        foreach ($roles as $role) {
            if (!is_string($role) || trim($role) === '') {
                throw new InvalidArgumentException('Every user role must be a non-empty string.');
            }

            if (in_array($role, ['ROLE_ADMIN', 'ROLE_SUPER_ADMIN'], true)) {
                throw new InvalidArgumentException('Administrator privileges cannot be assigned through generic role assignment.');
            }

            if (!preg_match('/^ROLE_[A-Z][A-Z0-9_]*$/D', $role)) {
                throw new InvalidArgumentException('User roles must follow the ROLE_ naming convention.');
            }
        }

        $this->roles = array_values(array_unique(array_filter($roles, static fn (string $role): bool => $role !== 'ROLE_USER')));

        return $this;
    }

    /**
    * Returns the current account lifecycle status.
    *
    * @return UserStatus Current account status.
    */
    public function getStatus(): UserStatus
    {
        return $this->status;
    }

    /**
    * Changes the account lifecycle status.
    *
    * Lifecycle transitions must be authorized and validated
    * by the User module's application services.
    *
    * @param UserStatus $status New account status.
    *
    * @return self Current entity instance.
    */
    public function setStatus(UserStatus $status): self
    {
        $this->status = $status;

        return $this;
    }

    /**
    * Determines whether the account may authenticate.
    *
    * This checks the account status only. The Security module
    * remains responsible for the complete authentication process.
    *
    * @return bool True only when the account is ACTIVE.
    */
    public function canAuthenticate(): bool
    {
        return $this->status->allowsAuthentication();
    }

    /**
    * Returns the email verification timestamp.
    *
    * @return DateTimeImmutable|null Verification timestamp,
    *                                or null if not verified.
    */
    public function getEmailVerifiedAt(): ?DateTimeImmutable
    {
        return $this->emailVerifiedAt;
    }

    /**
    * Records the successful verification of the email address.
    *
    * If no timestamp is supplied, the current date and time is used.
    *
    * This method does not automatically activate the account.
    * Account activation remains a separate lifecycle decision.
    *
    * @param DateTimeImmutable|null $verifiedAt Verification timestamp.
    *
    * @return self Current entity instance.
    */
    public function markEmailAsVerified(?DateTimeImmutable $verifiedAt = null): self {
        $this->emailVerifiedAt = $verifiedAt ?? new DateTimeImmutable();

        return $this;
    }

    /**
    * Clears the email verification timestamp.
    *
    * This is useful when an email change workflow requires
    * a new email address to be verified.
    *
    * The workflow must decide separately how the previous
    * verified email address is preserved during the transition.
    *
    * @return self Current entity instance.
    */
    public function clearEmailVerification(): self
    {
        $this->emailVerifiedAt = null;

        return $this;
    }

    /**
    * Returns the account creation timestamp.
    *
    * @return DateTimeImmutable Creation timestamp.
    */
    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
    * Returns the last entity modification timestamp.
    *
    * @return DateTimeImmutable Modification timestamp.
    */
    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
    * Returns the most recent successful login timestamp.
    *
    * @return DateTimeImmutable|null Last login timestamp,
    *                                or null if no login is recorded.
    */
    public function getLastLoginAt(): ?DateTimeImmutable
    {
        return $this->lastLoginAt;
    }

    /**
    * Records a successful login.
    *
    * If no timestamp is supplied, the current date and time is used.
    *
    * The Security module should call this method only after
    * successful authentication.
    *
    * @param DateTimeImmutable|null $loginAt Login timestamp.
    *
    * @return self Current entity instance.
    */
    public function recordSuccessfulLogin(?DateTimeImmutable $loginAt = null): self {
        $this->lastLoginAt = $loginAt ?? new DateTimeImmutable();

        return $this;
    }

    /**
    * Returns the canonical identifier used by Symfony Security.
    *
    * Email is the canonical identifier even when the user logs in
    * using a username. The custom User Provider resolves either
    * input and returns this entity.
    *
    * @return string Normalized email address.
    */
    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    /**
    * Erases temporary sensitive credentials.
    *
    * No temporary plain-text password is currently stored
    * in this entity, so no additional cleanup is required.
    *
    * @return void
    */
    public function eraseCredentials(): void
    {
        // No temporary sensitive credentials are stored in this entity.
    }

    /**
    * Updates the modification timestamp before Doctrine persists
    * an entity update.
    *
    * This callback is executed automatically by Doctrine ORM.
    *
    * @return void
    */
    #[ORM\PreUpdate]
    public function updateTimestamp(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }

    /**
     * Returns the current account security version.
     */
    public function getSecurityVersion(): int
    {
        return $this->securityVersion;
    }

    public function changeStatus(UserStatus $newStatus): void
    {
        if ($this->status === $newStatus) {
            return;
        }

        if (!$this->status->canTransitionTo($newStatus)) {
            throw new InvalidArgumentException(sprintf(
                'The account cannot transition from "%s" to "%s".',
                $this->status->value,
                $newStatus->value
            ));
        }

        if (
            $newStatus === UserStatus::ACTIVE
            && $this->emailVerifiedAt === null
        ) {
            throw new InvalidArgumentException(
                'An account cannot be activated before its email address is verified.'
            );
        }

        $this->status = $newStatus;

        // Invalidate all previously authenticated sessions.
        // This also prevents old sessions from becoming valid again
        // if the account is subsequently reactivated.
        $this->invalidateSecuritySessions();
    }

    /**
     * Invalidates previously authenticated sessions.
     *
     * Symfony's security system uses EquatableInterface when comparing
     * the refreshed database user with the user stored in the session.
     */
    public function invalidateSecuritySessions(): void
    {
        ++$this->securityVersion;
    }

    /**
     * Determines whether a refreshed user is equivalent to this user.
     *
     * A difference in security version, status, roles, or password
     * invalidates the existing authenticated session.
     */
    public function isEqualTo(UserInterface $user): bool
    {
        if (!$user instanceof self) {
            return false;
        }

        return $this->getUserIdentifier() === $user->getUserIdentifier() && $this->password === $user->password && $this->roles === $user->roles && $this->status === $user->status && $this->securityVersion === $user->securityVersion;
    }

    /**
     * Grants or revokes ordinary administrator privileges.
     *
     * Administrator privileges can only be assigned to active accounts
     * with verified email addresses.
     *
     * Super-administrator privileges cannot be changed through this method.
     *
     * Changing administrator privileges also invalidates existing sessions.
     *
     * @throws InvalidArgumentException When the requested operation is invalid.
     */
    public function setAdministratorPrivilege(bool $enabled): void
    {
        // Super-administrator privileges require a separate security procedure.
        if (in_array('ROLE_SUPER_ADMIN', $this->roles, true)) {
            throw new InvalidArgumentException('Super-administrator privileges cannot be modified here.');
        }

        $hasAdministratorRole = in_array('ROLE_ADMIN', $this->roles, true);

        // Do not perform unnecessary modifications.
        if ($hasAdministratorRole === $enabled) {
            return;
        }

        // An account must be active and email-verified before receiving
        // administrator privileges.
        if ($enabled) {
            if (!$this->canAuthenticate()) {
                throw new InvalidArgumentException('Administrator privileges can only be granted to active accounts.');
            }

            if ($this->emailVerifiedAt === null) {
                throw new InvalidArgumentException('Administrator privileges require a verified email address.');
            }

            $this->roles[] = 'ROLE_ADMIN';
        }
        else
        {
            $this->roles = array_values(array_filter($this->roles, static fn (string $role): bool => $role !== 'ROLE_ADMIN'));
        }

        // Invalidate sessions authenticated with the previous privileges.
        $this->invalidateSecuritySessions();
    }
}
