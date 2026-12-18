<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Support\Authorization;

use RefactorCircus\Keystone\Authorization\Abilities;

/**
 * The abilities Heckler checks, declared in Keystone's `Abilities` registry
 * from `HecklerServiceProvider::boot()`, so a role store (Guardian) can list
 * and grant them. The bundled policies ask them by the names in
 * `heckler.abilities`.
 */
final class HecklerAbilities
{
    public const string SUBMIT = 'heckler.reports.submit';

    public const string VIEW_ANY = 'heckler.reports.view-any';

    public const string MANAGE = 'heckler.reports.manage';

    public const string VIEW_AUDIT = 'heckler.audit.view';

    /**
     * Every ability Heckler declares, with its description.
     *
     * @var array<string, string>
     */
    public const array ABILITIES = [
        self::SUBMIT => 'Send feedback, and read and change the consent of your own reports.',
        self::VIEW_ANY => 'Read every feedback report and the inbox.',
        self::MANAGE => 'Approve, retry and dismiss feedback reports, and write their public note.',
        self::VIEW_AUDIT => "Read Heckler's whole history in the audit log.",
    ];

    /**
     * The abilities the built-in `member` role gets; `admin` gets all.
     *
     * @var list<string>
     */
    public const array MEMBER = [self::SUBMIT];

    /**
     * The config key (under `heckler.abilities`) of each ability.
     *
     * @var array<string, string>
     */
    public const array KEYS = [
        'submit' => self::SUBMIT,
        'view_any' => self::VIEW_ANY,
        'manage' => self::MANAGE,
        'view_audit' => self::VIEW_AUDIT,
    ];

    public static function define(Abilities $abilities): void
    {
        foreach (self::ABILITIES as $ability => $description) {
            $abilities->define($ability, $description, self::grantTo($ability));
        }
    }

    /**
     * The default roles an ability is granted to.
     *
     * @return array<int, string>
     */
    public static function grantTo(string $ability): array
    {
        if (! array_key_exists($ability, self::ABILITIES)) {
            return [];
        }

        return in_array($ability, self::MEMBER, true) ? ['admin', 'member'] : ['admin'];
    }

    /**
     * The ability name configured under `heckler.abilities.{key}`, or
     * Heckler's own.
     */
    public static function name(string $key): string
    {
        $ability = config('heckler.abilities.'.$key);

        return is_string($ability) && $ability !== '' ? $ability : self::KEYS[$key];
    }
}
