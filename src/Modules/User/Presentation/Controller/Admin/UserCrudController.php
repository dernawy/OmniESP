<?php

declare(strict_types=1);

namespace App\Modules\User\Presentation\Controller\Admin;

use App\Modules\User\Domain\Entity\User;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\ArrayField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Administrative interface for registered OmniESP users.
 *
 * Security responsibilities:
 * - Only administrators can access this controller.
 * - Email addresses cannot be edited directly.
 * - Passwords are never displayed or edited.
 * - Roles cannot be edited through generic CRUD forms.
 * - Account status changes use a dedicated application service.
 * - User creation and deletion are disabled.
 */
#[IsGranted('ROLE_ADMIN')]
final class UserCrudController extends AbstractCrudController
{
    /**
     * Returns the Doctrine entity managed by this CRUD controller.
     */
    public static function getEntityFqcn(): string
    {
        return User::class;
    }

    /**
     * Configures the user listing and editing interface.
     */
    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('User')
            ->setEntityLabelInPlural('Users')
            ->setPageTitle(Crud::PAGE_INDEX, 'User Management')
            ->setPageTitle(Crud::PAGE_EDIT, 'Edit User')
            ->setSearchFields([
                'firstName',
                'lastName',
                'username',
                'email',
            ])
            ->setDefaultSort([
                'createdAt' => 'DESC',
            ])
            ->setPaginatorPageSize(25);
    }

    /**
     * Configures available actions.
     *
     * The status-management action is displayed to administrators.
     * Role management is restricted to super administrators.
     */
    public function configureActions(Actions $actions): Actions
    {
        $actions = $actions->disable(Action::NEW, Action::DELETE);

        $manageStatus = Action::new('manageStatus', 'Account status', 'fa fa-solid fa-user-gear')->setTemplatePath('modules/admin/actions/user_status_action.html.twig');

        $actions = $actions->add(Crud::PAGE_INDEX, $manageStatus);

        if ($this->isGranted('ROLE_SUPER_ADMIN')) {
            $manageRoles = Action::new('manageRoles', 'Manage roles', 'fa fa-solid fa-user-shield')
                ->linkToRoute('admin_user_roles', static fn (User $user): array => ['id' => $user->getId(),])
                ->displayIf(static fn (User $user): bool => !in_array('ROLE_SUPER_ADMIN', $user->getRoles(), true)
            );

            $actions = $actions->add(Crud::PAGE_INDEX, $manageRoles);
        }

        return $actions;
    }

    /**
     * Configures fields displayed in the user listing and edit form.
     *
     * Sensitive fields are intentionally excluded from editable forms.
     */
    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();

        yield TextField::new('firstName', 'First name');

        yield TextField::new('lastName', 'Last name');

        yield TextField::new('username', 'Username');

        yield EmailField::new('email', 'Email address')->setFormTypeOption('disabled', true);

        yield EmailField::new('pendingEmail', 'Pending email')->hideOnForm();

        yield TextField::new('status', 'Account status')->formatValue(static fn ($value): string => $value instanceof \BackedEnum ? $value->value : (string) $value)->hideOnForm();

        yield ArrayField::new('roles', 'Assigned roles')->hideOnForm();

        yield DateTimeField::new('emailVerifiedAt', 'Email verified at')->hideOnForm();

        yield DateTimeField::new('createdAt', 'Registered at')->hideOnForm();

        yield DateTimeField::new('updatedAt', 'Last updated')->hideOnForm();

        yield DateTimeField::new('lastLoginAt', 'Last login')->hideOnForm();
    }
}
