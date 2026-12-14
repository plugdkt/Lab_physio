<?php
declare(strict_types=1);

/**
 * MariaDB PDO wrapper for AppDoc + AppMeta.
 */
final class Db
{
    public const COLLECTIONS = [
        'teachers',
        'rooms',
        'courses',
        'topics',
        'users',
        'terms',
        'term_teachers',
        'sections',
        'lectures',
        'lec_plans',
        'lab_plans',
        'assignments',
    ];

    /** @var PDO */
    private $pdo;

    /** @param array<string,mixed> $cfg */
    public function __construct(array $cfg)
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $cfg['host'] ?? '127.0.0.1',
            (int)($cfg['port'] ?? 3306),
            $cfg['database'] ?? 'ssp_up',
            $cfg['charset'] ?? 'utf8mb4'
        );

        $this->pdo = new PDO(
            $dsn,
            (string)($cfg['username'] ?? ''),
            (string)($cfg['password'] ?? ''),
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]
        );
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    public static function isValidCollection(string $col): bool
    {
        return in_array($col, self::COLLECTIONS, true);
    }

    public static function isValidDocId(string $id): bool
    {
        if ($id === '' || strlen($id) > 200) {
            return false;
        }
        // Reject control characters and path separators
        return preg_match('/[\x00-\x1f\x7f\/\\\\]/', $id) !== 1;
    }

    public function getVersion(): int
    {
        $stmt = $this->pdo->query('SELECT `Version` FROM `AppMeta` WHERE `Id` = 1');
        $val = $stmt->fetchColumn();
        if ($val === false) {
            $this->pdo->exec('INSERT IGNORE INTO `AppMeta` (`Id`, `Version`) VALUES (1, 0)');
            return 0;
        }
        return (int)$val;
    }

    public function bumpVersion(): int
    {
        $this->pdo->exec('INSERT IGNORE INTO `AppMeta` (`Id`, `Version`) VALUES (1, 0)');
        $this->pdo->exec('UPDATE `AppMeta` SET `Version` = `Version` + 1 WHERE `Id` = 1');
        return $this->getVersion();
    }

    /**
     * @return array<int,array{Col:string,DocId:string,Json:string}>
     */
    public function getAllDocs(): array
    {
        $stmt = $this->pdo->query('SELECT `Col`, `DocId`, `Json` FROM `AppDoc`');
        return $stmt->fetchAll();
    }

    /**
     * @return array<int,array{DocId:string,Json:string}>
     */
    public function getDocsByCol(string $col): array
    {
        $stmt = $this->pdo->prepare('SELECT `DocId`, `Json` FROM `AppDoc` WHERE `Col` = ?');
        $stmt->execute([$col]);
        return $stmt->fetchAll();
    }

    public function getDocJson(string $col, string $docId): ?string
    {
        $stmt = $this->pdo->prepare('SELECT `Json` FROM `AppDoc` WHERE `Col` = ? AND `DocId` = ?');
        $stmt->execute([$col, $docId]);
        $val = $stmt->fetchColumn();
        return $val === false ? null : (string)$val;
    }

    public function upsertDoc(string $col, string $docId, string $json): int
    {
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO `AppDoc` (`Col`, `DocId`, `Json`, `UpdatedAt`) ' .
                'VALUES (?, ?, ?, UTC_TIMESTAMP()) ' .
                'ON DUPLICATE KEY UPDATE `Json` = VALUES(`Json`), `UpdatedAt` = UTC_TIMESTAMP()'
            );
            $stmt->execute([$col, $docId, $json]);
            $ver = $this->bumpVersion();
            $this->pdo->commit();
            return $ver;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function deleteDoc(string $col, string $docId): int
    {
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare('DELETE FROM `AppDoc` WHERE `Col` = ? AND `DocId` = ?');
            $stmt->execute([$col, $docId]);
            $ver = $this->bumpVersion();
            $this->pdo->commit();
            return $ver;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}
