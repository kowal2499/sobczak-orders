<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Status changes and production start move from the ROLE_PRODUCTION legacy role to grants.
 * The grants are grouped in one grants role, meant to replace ROLE_PRODUCTION step by step, and the
 * role goes to everyone who could do it until now (ROLE_PRODUCTION, also through the ROLE_ADMIN
 * hierarchy), so the deploy changes nobody's access.
 *
 * Grants are inserted here because app:module:register runs after the migrations; it later only
 * refreshes their names and options from module.yaml.
 */
final class Version20261223120000 extends AbstractMigration
{
    private const ROLE_NAME = 'Pracownik produkcji (podstawowe)';
    private const GRANTS = [
        ['order.status', 'warehouse'],
        ['order.status', 'archive'],
        ['order.status', 'trash'],
        ['order.status', 'restore'],
        ['production.start', null],
    ];

    public function getDescription(): string
    {
        return 'Grants order.status and production.start in a grants role for ROLE_PRODUCTION and ROLE_ADMIN users';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            "INSERT INTO auth_grant (module_id, slug, name, description, type, options)
             SELECT module_id, 'order.status', 'Zmiana statusu zamówienia',
                    'Przenoszenie zamówienia do magazynu, archiwum i kosza oraz przywracanie z kosza',
                    'select', ?
             FROM auth_grant
             WHERE slug = 'order.manage'
               AND NOT EXISTS (SELECT 1 FROM (SELECT slug FROM auth_grant) g WHERE g.slug = 'order.status')",
            [json_encode([
                ['label' => 'Magazyn', 'optionSlug' => 'warehouse'],
                ['label' => 'Archiwum', 'optionSlug' => 'archive'],
                ['label' => 'Kosz', 'optionSlug' => 'trash'],
                ['label' => 'Przywracanie z kosza', 'optionSlug' => 'restore'],
            ], JSON_UNESCAPED_UNICODE)]
        );
        $this->addSql(
            "INSERT INTO auth_grant (module_id, slug, name, description, type, options)
             SELECT module_id, 'production.start', 'Zlecanie produkcji',
                    'Zlecenie produkcji zamówienia oczekującego', 'boolean', '[]'
             FROM auth_grant
             WHERE slug = 'production.panel'
               AND NOT EXISTS (SELECT 1 FROM (SELECT slug FROM auth_grant) g WHERE g.slug = 'production.start')"
        );

        $this->addSql(
            'INSERT INTO auth_role (name)
             SELECT ? FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM auth_role WHERE name = ?)',
            [self::ROLE_NAME, self::ROLE_NAME]
        );

        // NOT EXISTS everywhere: there is no unique index to lean on, and a NULL option slug would
        // slip past one anyway, because MySQL treats NULLs in a unique index as distinct
        foreach (self::GRANTS as [$slug, $option]) {
            $this->addSql(
                'INSERT INTO auth_role_grant_value (role_id, grant_id, grant_option_slug, value)
                 SELECT r.id, g.id, ?, 1
                 FROM auth_role r
                 JOIN auth_grant g ON g.slug = ?
                 WHERE r.name = ?
                   AND NOT EXISTS (
                       SELECT 1 FROM auth_role_grant_value v
                       WHERE v.role_id = r.id AND v.grant_id = g.id AND v.grant_option_slug <=> ?
                   )',
                [$option, $slug, self::ROLE_NAME, $option]
            );
        }

        $this->addSql(
            "INSERT INTO auth_user_role (user_id, role_id)
             SELECT u.id, r.id
             FROM user u
             JOIN auth_role r ON r.name = ?
             WHERE (u.roles LIKE '%\"ROLE_PRODUCTION\"%' OR u.roles LIKE '%\"ROLE_ADMIN\"%')
               AND NOT EXISTS (SELECT 1 FROM auth_user_role ur WHERE ur.user_id = u.id AND ur.role_id = r.id)",
            [self::ROLE_NAME]
        );
    }

    public function down(Schema $schema): void
    {
        $roleIds = '(SELECT id FROM (SELECT id FROM auth_role WHERE name = ?) AS r)';
        $this->addSql("DELETE FROM auth_user_role WHERE role_id IN $roleIds", [self::ROLE_NAME]);
        $this->addSql("DELETE FROM auth_role_grant_value WHERE role_id IN $roleIds", [self::ROLE_NAME]);
        $this->addSql('DELETE FROM auth_role WHERE name = ?', [self::ROLE_NAME]);

        foreach (['order.status', 'production.start'] as $slug) {
            $grantIds = '(SELECT id FROM (SELECT id FROM auth_grant WHERE slug = ?) AS g)';
            $this->addSql("DELETE FROM auth_role_grant_value WHERE grant_id IN $grantIds", [$slug]);
            $this->addSql("DELETE FROM auth_user_grant_value WHERE grant_id IN $grantIds", [$slug]);
            $this->addSql('DELETE FROM auth_grant WHERE slug = ?', [$slug]);
        }
    }
}
