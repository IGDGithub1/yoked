<?php

declare(strict_types=1);

namespace Yoked\Auth;

use InvalidArgumentException;
use Yoked\Db\Db;

/**
 * Accounts. Created from the command line for now: there is no sign-up screen.
 */
final class Users
{
    public const int MIN_PASSWORD_LENGTH = 10;

    /** A bcrypt hash of a random string, used to time-match checks for unknown emails. */
    private const string DUMMY_HASH = '$2y$12$pTvF297AsM0I4MexrnGcX.dhMJPYEnmpAFF25dRNOtVVy0oCMwF6i';

    /** Columns safe to send to the client. Never the hash. */
    private const string PUBLIC_COLUMNS = 'id, email, display_name, units, timezone, status, created_at';

    public function __construct(private readonly Db $db)
    {
    }

    public function create(string $email, string $displayName, string $password): int
    {
        $email = self::normaliseEmail($email);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException("Not a valid email address: {$email}");
        }
        $displayName = trim($displayName);
        if ($displayName === '') {
            throw new InvalidArgumentException('A display name is required.');
        }
        self::assertPassword($password);
        if ($this->findByEmail($email) !== null) {
            throw new InvalidArgumentException("An account already exists for {$email}");
        }
        return $this->db->insert(
            'INSERT INTO users (email, display_name, password_hash) VALUES (?, ?, ?)',
            [$email, $displayName, password_hash($password, PASSWORD_DEFAULT)],
        );
    }

    public function setPassword(int $userId, string $password): void
    {
        self::assertPassword($password);
        $this->db->run(
            'UPDATE users SET password_hash = ? WHERE id = ?',
            [password_hash($password, PASSWORD_DEFAULT), $userId],
        );
    }

    /** @param 'imperial'|'metric' $units */
    public function setUnits(int $userId, string $units): void
    {
        $this->db->run('UPDATE users SET units = ? WHERE id = ?', [$units, $userId]);
    }

    /** An IANA time zone name, such as Europe/London. Check it with isTimezone() first. */
    public function setTimezone(int $userId, string $timezone): void
    {
        if (!self::isTimezone($timezone)) {
            throw new InvalidArgumentException("Not a time zone: {$timezone}");
        }
        $this->db->run('UPDATE users SET timezone = ? WHERE id = ?', [$timezone, $userId]);
    }

    /**
     * An IANA zone name this server's PHP can use. Browsers report these names, some of them old
     * aliases (Asia/Calcutta) that only some builds of PHP know. Offsets ("+05:30") and
     * abbreviations ("EST") are refused: they have no daylight saving rules.
     */
    public static function isTimezone(string $name): bool
    {
        if ($name !== 'UTC' && preg_match('#^[A-Za-z_]+(/[A-Za-z0-9_+\-]+)+$#', $name) !== 1) {
            return false;
        }
        try {
            new \DateTimeZone($name);
            return true;
        } catch (\Exception) {
            return false;
        }
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return $this->db->one('SELECT ' . self::PUBLIC_COLUMNS . ' FROM users WHERE id = ?', [$id]);
    }

    /** @return array<string, mixed>|null */
    public function findByEmail(string $email): ?array
    {
        return $this->db->one(
            'SELECT ' . self::PUBLIC_COLUMNS . ' FROM users WHERE email = ?',
            [self::normaliseEmail($email)],
        );
    }

    /**
     * The account for these credentials, or null. Upgrades the hash when PHP's default
     * algorithm has moved on since it was written.
     *
     * @return array<string, mixed>|null
     */
    public function verify(string $email, string $password): ?array
    {
        $row = $this->db->one(
            'SELECT id, password_hash FROM users WHERE email = ? AND status = ?',
            [self::normaliseEmail($email), 'active'],
        );
        // An unknown email is checked against a dummy hash, so it takes as long as a real
        // check and response time does not reveal which email addresses have accounts.
        $hash = $row === null ? self::DUMMY_HASH : (string) $row['password_hash'];
        $matches = password_verify($password, $hash);
        if ($row === null || !$matches) {
            return null;
        }
        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            $this->setPassword((int) $row['id'], $password);
        }
        return $this->find((int) $row['id']);
    }

    public static function normaliseEmail(string $email): string
    {
        return strtolower(trim($email));
    }

    private static function assertPassword(string $password): void
    {
        if (mb_strlen($password) < self::MIN_PASSWORD_LENGTH) {
            throw new InvalidArgumentException(
                'Passwords need at least ' . self::MIN_PASSWORD_LENGTH . ' characters.'
            );
        }
    }
}
