<?php

declare(strict_types=1);

namespace App\Enum;

enum UserRole: string
{
    case User = 'ROLE_USER';
    case Candidat = 'ROLE_CANDIDAT';
    case Etablissement = 'ROLE_ETABLISSEMENT';
    case Agent = 'ROLE_AGENT';
    case Commission = 'ROLE_COMMISSION';
    case Admin = 'ROLE_ADMIN';
    case SuperAdmin = 'ROLE_SUPER_ADMIN';

    public function label(): string
    {
        return match ($this) {
            self::User => 'Utilisateur',
            self::Candidat => 'Candidat',
            self::Etablissement => 'Établissement',
            self::Agent => 'Agent',
            self::Commission => 'Commission',
            self::Admin => 'Administrateur',
            self::SuperAdmin => 'Super Administrateur',
        };
    }

    /**
     * Seul un Super Administrateur ($canManageAdmins = true) peut attribuer les rôles ROLE_ADMIN et ROLE_SUPER_ADMIN.
     *
     * @return array<string, string>
     */
    public static function assignableChoices(bool $canManageAdmins = false): array
    {
        $roles = [
            self::Candidat,
            self::Etablissement,
            self::Agent,
            self::Commission,
        ];

        if ($canManageAdmins) {
            $roles[] = self::Admin;
            $roles[] = self::SuperAdmin;
        }

        $choices = [];
        foreach ($roles as $role) {
            $choices[$role->label()] = $role->value;
        }

        return $choices;
    }
}
