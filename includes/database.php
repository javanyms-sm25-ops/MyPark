<?php

// Keep individual statements below the default XAMPP packet size.
const MYPARK_DATABASE_PART_BYTES = 256 * 1024;
require_once __DIR__ . '/database-users.php';
require_once __DIR__ . '/database-tables.php';
require_once __DIR__ . '/payment-records.php';

function mypark_database(): PDO {
    static $database;
    if ($database instanceof PDO) return $database;

    $config = require dirname(__DIR__) . '/config/database.php';
    $dsn = "mysql:host={$config['host']};port={$config['port']};charset=utf8mb4;dbname=";
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_TIMEOUT => 4,
    ];
    try {
        $database = new PDO($dsn . $config['name'], $config['user'], $config['password'], $options);
    } catch (PDOException $error) {
        // Older local installs already store their records under this schema name.
        $usingLocalDefault = $config['name'] === 'MyPark'
            && (getenv('MYPARK_DB_NAME') === false || getenv('MYPARK_DB_NAME') === '')
            && in_array($config['host'], ['127.0.0.1', 'localhost', '::1'], true);
        if (!$usingLocalDefault || (int)($error->errorInfo[1] ?? 0) !== 1049) {
            throw $error;
        }
        $database = new PDO($dsn . 'mypark_sabah', $config['user'], $config['password'], $options);
    }
    $database->exec('SET SESSION innodb_lock_wait_timeout = 10');
    return $database;
}

/** Keep an individual operation atomic within the request transaction. */
function mypark_database_action(PDO $database, callable $operation): mixed {
    $database->exec('SAVEPOINT mypark_action');
    try {
        $result = $operation();
        $database->exec('RELEASE SAVEPOINT mypark_action');
        return $result;
    } catch (Throwable $error) {
        if ($database->inTransaction()) {
            $database->exec('ROLLBACK TO SAVEPOINT mypark_action');
            $database->exec('RELEASE SAVEPOINT mypark_action');
        }
        throw $error;
    }
}

function mypark_database_error(string $stage, Throwable $error): void {
    $diagnostic = $error instanceof PDOException
        ? sprintf('SQLSTATE=%s MariaDB=%d', $error->errorInfo[0] ?? $error->getCode(), $error->errorInfo[1] ?? 0)
        : sprintf('%s at %s:%d', get_class($error), basename($error->getFile()), $error->getLine());
    error_log(sprintf('MyPark database unavailable while %s (%s).', $stage, $diagnostic));
    http_response_code(503);
    header_remove('Location');
    header_remove('Content-Disposition');
    header_remove('Content-Length');
    header('Cache-Control: no-store');
    require_once __DIR__ . '/localization.php';
    $message = t('MyPark could not connect to its records. Wait a moment and try again.');
    if (defined('MYPARK_JSON_REQUEST') || str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/')) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => $message, 'message' => $message]);
    } else {
        header('Content-Type: text/html; charset=utf-8');
        header('Content-Language: ' . current_language());
        require __DIR__ . '/database-recovery.php';
    }
}

final class MyParkData {
    private const PROFILE_PHOTO_DIR = __DIR__ . '/../assets/images/profiles';
    private const COLLECTIONS = [
        'users', 'lots', 'bookings', 'wallets', 'receipts', 'reviews',
        'staff_fines', 'staff_maintenance', 'staff_audit', 'staff_counters', 'staff_requests', 'staff_leave_requests',
        'oku_submissions', 'oku_latest', 'parking_notifications', 'parking_zone_notice_at',
        'business_rules', 'pending_registrations', 'parking_pass_plan', 'parking_passes',
    ];
    private const LEGACY_COLLECTIONS = [
        'demo_users' => 'users', 'demo_lots' => 'lots', 'demo_bookings' => 'bookings',
        'demo_wallets' => 'wallets', 'demo_receipts' => 'receipts', 'demo_reviews' => 'reviews',
    ];
    private const LEGACY_KEYS = [
        'demo_wallet_balance', 'demo_wallet_transactions', 'vehicle_account_scope', 'saved_vehicles', 'default_vehicle_ids',
    ];

    public static array $records = [];
    private static bool $reviewsAvailable = true;

    public static function reviewsAvailable(): bool {
        return self::$reviewsAvailable;
    }
    private static string $workspaceId;
    private static ?array $profilePhotoFiles = null;

    public static function workspace(): string {
        return self::$workspaceId;
    }

    public static function start(): void {
        $session = $_SESSION;
        $legacy = isset($session['demo_users'], $session['demo_lots']);
        $oldScope = $session['vehicle_account_scope'] ?? '';
        $workspace = self::sessionWorkspace($session);

        try {
            $database = mypark_database();
            $workspace = self::linkedLocalWorkspace($database, $workspace, $session);
            $_SESSION = $session;
            $database->beginTransaction();
            // The workspace row serializes mutations from different browsers, including
            // booking availability, generated IDs, and wallet balance changes.
            $lock = $database->prepare('INSERT INTO mypark_workspaces (id) VALUES (?)
                ON DUPLICATE KEY UPDATE id = id');
            $lock->execute([$workspace]);
            $newWorkspace = $lock->rowCount() === 1;
            self::$workspaceId = $workspace;
            self::migrateWorkspace($database, $workspace);
            $original = self::load($database, $workspace);
            self::$records = $original;

            if ($newWorkspace && $legacy) {
                $keys = [...self::COLLECTIONS, ...MYPARK_WORKSPACE_COUNTERS];
                self::$records = array_intersect_key($session, array_fill_keys($keys, true));
                foreach (self::LEGACY_COLLECTIONS as $old => $new) {
                    if (isset($session[$old])) self::$records[$new] ??= $session[$old];
                }
                foreach (self::$records['users'] ?? [] as $key => $account) {
                    if (($account['role'] ?? null) === 'user') self::$records['users'][$key]['role'] = 'driver';
                }
                $owner = $session['user']['id'] ?? null;
                if ($owner !== null && isset($session['demo_wallet_balance'])) {
                    self::$records['wallets'][$owner] ??= [
                        'balance' => $session['demo_wallet_balance'],
                        'transactions' => $session['demo_wallet_transactions'] ?? [],
                    ];
                }
                require_once __DIR__ . '/database-migration.php';
                mypark_import_legacy($database, $oldScope, $session);
            }
            self::moveLegacyOkuPhotos();
        } catch (Throwable $error) {
            if (isset($database) && $database->inTransaction()) $database->rollBack();
            mypark_database_error('loading records', $error);
            exit;
        }

        // Redirects and API responses must wait until their writes have committed.
        ob_start();
        $responseBuffer = ob_get_level();
        register_shutdown_function(static function () use ($database, $original, $session, $responseBuffer) {
            $lastError = error_get_last();
            $fatal = $lastError && in_array($lastError['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true);
            $committed = false;
            try {
                if ($fatal) throw new RuntimeException('Request ended before database commit.');
                if (http_response_code() >= 500) {
                    $database->rollBack();
                    if (self::$profilePhotoFiles !== null) $_SESSION = $session;
                    return;
                }
                self::save($database, $original);
                $database->commit();
                $committed = true;

                foreach ([...self::COLLECTIONS, ...MYPARK_WORKSPACE_COUNTERS, ...self::LEGACY_KEYS, ...array_keys(self::LEGACY_COLLECTIONS)] as $key) {
                    unset($_SESSION[$key]);
                }
                $_SESSION['mypark_workspace'] = self::$workspaceId;
            } catch (Throwable $error) {
                if ($database->inTransaction()) $database->rollBack();
                $_SESSION = $session;
                while (ob_get_level() > $responseBuffer) ob_end_clean();
                if (ob_get_level() === $responseBuffer) ob_clean();
                mypark_database_error($fatal ? 'handling the request' : 'saving records', $error);
            } finally {
                if (self::$profilePhotoFiles !== null) {
                    $unusedFile = self::$profilePhotoFiles[$committed ? 'previous' : 'current'];
                    self::removeProfilePhotoFile($unusedFile);
                }
            }
        });
    }

    public static function setProfilePhoto(string $accountKey, string $mime, string $bytes): string {
        $extension = match ($mime) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        };
        $filename = bin2hex(random_bytes(16)) . '.' . $extension;
        $path = self::PROFILE_PHOTO_DIR . '/' . $filename;
        $photo = 'data:' . $mime . ';base64,' . base64_encode($bytes);
        $file = @fopen($path, 'xb');
        if ($file === false) {
            error_log('MyPark could not open the profile photo directory for writing.');
            throw new RuntimeException('Photo upload failed. Please choose the file again.');
        }
        $written = @fwrite($file, $bytes);
        $closed = @fclose($file);
        if ($written !== strlen($bytes) || !$closed) {
            self::removeProfilePhotoFile($filename);
            error_log('MyPark could not write a complete profile photo file.');
            throw new RuntimeException('Photo upload failed. Please choose the file again.');
        }

        $account = &self::$records['users'][$accountKey];
        self::$profilePhotoFiles = ['current' => $filename, 'previous' => $account['photo_file'] ?? null];
        $account['photo_file'] = $filename;
        $account['photo'] = $photo;
        return $photo;
    }

    public static function removeProfilePhoto(string $accountKey): void {
        $account = &self::$records['users'][$accountKey];
        self::$profilePhotoFiles = ['current' => null, 'previous' => $account['photo_file'] ?? null];
        unset($account['photo'], $account['photo_file']);
    }

    private static function removeProfilePhotoFile(mixed $filename): void {
        if (!is_string($filename) || !preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', $filename)) return;
        $path = self::PROFILE_PHOTO_DIR . '/' . $filename;
        if (is_file($path) && !@unlink($path)) error_log('MyPark could not remove an unused profile photo.');
    }

    /**
     * An explicit local link lets an authenticated legacy operator use the
     * shared workspace without reassigning other accounts or their records.
     */
    private static function linkedLocalWorkspace(PDO $db, string $workspace, array &$session): string {
        $path = dirname(__DIR__) . '/config/workspace-links.local.php';
        $role = $session['user']['role'] ?? null;
        if (!in_array($role, ['superadmin', 'staff'], true) || !is_file($path)) return $workspace;
        $config = require $path;
        $link = $role === 'staff' ? ($config['staff'][$workspace] ?? null) : ($config[$workspace] ?? null);
        if (!$link) return $workspace;

        $query = $db->prepare("SELECT user_id,login_key,full_name,email,password_hash,blocked,metadata FROM users
            WHERE workspace_id=? AND email=? AND role=?");
        $query->execute([$workspace, $link['email'], $role]);
        $source = $query->fetch();
        $now = time();
        if (!$source || mypark_account_is_blocked((bool)$source['blocked'], json_decode($source['metadata'], true)['blocked_until'] ?? null, $now)
            || (int)$source['user_id'] !== $session['user']['id']
            || $source['login_key'] !== (string)($session['mypark_account_key'] ?? '')
            || !hash_equals($link['source'], hash('sha256', $source['password_hash']))
            || !account_login_matches_password($session, $source['password_hash'])) return $workspace;

        $query->execute([$link['workspace'], $link['email'], $role]);
        $target = $query->fetch();
        if (!$target || mypark_account_is_blocked((bool)$target['blocked'], json_decode($target['metadata'], true)['blocked_until'] ?? null, $now)
            || !hash_equals($link['target'], hash('sha256', $target['password_hash']))) return $workspace;

        $session['mypark_workspace'] = $link['workspace'];
        $session['mypark_account_key'] = $target['login_key'];
        $session['user'] = ['id'=>(int)$target['user_id'], 'name'=>$target['full_name'],
            'email'=>$target['email'], 'role'=>$role];
        $session['demo_login']['password_fingerprint'] = $link['target'];
        unset($session['csrf']);
        return $link['workspace'];
    }

    private static function sessionWorkspace(array $session): string {
        return $session['mypark_workspace'] ?? (isset($session['demo_users'], $session['demo_lots'])
            ? (($session['vehicle_account_scope'] ?? '') ?: substr(hash('sha256', session_id()), 0, 48))
            : 'shared');
    }

    private static function moveLegacyOkuPhotos(): void {
        foreach (self::$records['oku_submissions'] ?? [] as $id => $submission) {
            if (!isset($submission['proof_bytes'])) continue;
            self::storeOkuPhoto((string)$id, $submission['proof_bytes']);
            unset(self::$records['oku_submissions'][$id]['proof_bytes']);
        }
    }

    private static function okuPhotoOperation(callable $operation): mixed {
        try {
            return $operation(mypark_database(), self::workspace());
        } catch (PDOException $error) {
            error_log('MyPark OKU photo storage SQL error: ' . $error->getCode());
            throw new RuntimeException('Private proof storage is unavailable. Please try again later.', 503, $error);
        }
    }

    public static function storeOkuPhoto(string $id, string $bytes): void {
        self::okuPhotoOperation(static function (PDO $db, string $workspace) use ($id, $bytes): void {
            mypark_database_action($db, static function () use ($db, $workspace, $id, $bytes): void {
                $insert = $db->prepare('INSERT INTO oku_proof_photos (workspace_id, submission_id, part_number, bytes)
                    VALUES (?, ?, ?, ?)');
                foreach (str_split($bytes, MYPARK_DATABASE_PART_BYTES) as $partNumber => $part) {
                    $insert->execute([$workspace, $id, $partNumber, $part]);
                }
            });
        });
    }

    public static function readOkuPhoto(string $id): string {
        return self::okuPhotoOperation(static function (PDO $db, string $workspace) use ($id): string {
            $query = $db->prepare('SELECT bytes FROM oku_proof_photos
                WHERE workspace_id = ? AND submission_id = ? ORDER BY part_number');
            $query->execute([$workspace, $id]);
            return implode('', $query->fetchAll(PDO::FETCH_COLUMN));
        });
    }

    public static function deleteOkuPhoto(string $id): void {
        self::okuPhotoOperation(static function (PDO $db, string $workspace) use ($id): void {
            $query = $db->prepare('DELETE FROM oku_proof_photos WHERE workspace_id = ? AND submission_id = ?');
            $query->execute([$workspace, $id]);
        });
    }

    /** Run under the workspace lock. Keep source rows until every write succeeds. */
    public static function migrateWorkspace(PDO $db, string $workspace): int {
        if (!mypark_legacy_records_exist($db)) return 0;

        $moved = mypark_users_migrate($db, $workspace);
        $query = $db->prepare('SELECT collection, record_key, payload FROM mypark_records
            WHERE workspace_id = ? ORDER BY collection, position');
        $query->execute([$workspace]);
        $legacy = $query->fetchAll();
        if (!$legacy) return $moved;
        $parts = $db->prepare('SELECT bytes FROM mypark_record_parts
            WHERE workspace_id = ? AND collection = ? AND record_key = ? ORDER BY part_number');
        $records = [];
        foreach ($legacy as $row) {
            $collection = self::LEGACY_COLLECTIONS[$row['collection']] ?? $row['collection'];
            $key = $row['record_key'];
            $payload = $row['payload'];
            if ($payload === 'null') {
                $parts->execute([$workspace, $row['collection'], $key]);
                $payload = implode('', $parts->fetchAll(PDO::FETCH_COLUMN));
            }
            $value = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
            if (in_array($collection, MYPARK_WORKSPACE_COUNTERS, true)) {
                $key = $collection;
                $collection = 'workspace_counters';
            } elseif (!in_array($collection, self::COLLECTIONS, true)) {
                throw new UnexpectedValueException('Unknown legacy record collection. Migration was stopped.');
            }
            if ($collection === 'oku_submissions' && isset($value['proof_bytes'])) {
                mypark_migrate_oku_photo($db, $workspace, mypark_record_key($collection, $key, $value), $value['proof_bytes']);
                unset($value['proof_bytes']);
            }
            if (isset(MYPARK_NATURAL_KEYS[$collection])) {
                if (MYPARK_TABLES[$collection][2] === null) {
                    $key = mypark_record_key($collection, $key, $value);
                } else {
                    $children = [];
                    foreach ($value as $childKey => $child) {
                        $childId = mypark_record_key($collection, $childKey, $child);
                        if (isset($children[$childId])) throw new RuntimeException("Duplicate legacy ID in $collection.");
                        $children[$childId] = $child;
                    }
                    $value = $children;
                }
            }
            if (array_key_exists($key, $records[$collection] ?? []) && $records[$collection][$key] != $value) {
                throw new RuntimeException("Conflicting legacy records in $collection.");
            }
            $records[$collection][$key] = $value;
        }

        foreach ($records as $collection => $items) {
            $existing = mypark_collection_load($db, $workspace, $collection);
            $combined = $existing;
            foreach ($items as $key => $value) {
                if (array_key_exists($key, $existing) && $existing[$key] != $value) {
                    throw new RuntimeException("Existing $collection records conflict with the legacy data.");
                }
                $combined[$key] ??= $value;
            }
            mypark_collection_save($db, $workspace, $collection, $existing, $combined);
            $stored = mypark_collection_load($db, $workspace, $collection);
            // Empty child lists never had any actual records.
            $grouped = MYPARK_TABLES[$collection][2] !== null;
            foreach ($items as $key => $value) {
                if ($grouped && $value === []) continue;
                if ($collection === 'wallets') {
                    $value['transactions'] ??= [];
                    if (($value['pin_attempts'] ?? null) === []) unset($value['pin_attempts']);
                }
                if (!array_key_exists($key, $stored) || $stored[$key] != $value) {
                    throw new RuntimeException("Could not verify the migrated $collection data.");
                }
            }
        }
        $db->prepare('DELETE FROM mypark_records WHERE workspace_id = ?')->execute([$workspace]);
        return $moved + count($legacy);
    }

    /** Read one account photo using the same workspace as the signed-in administrator. */
    public static function readAccountPhoto(array $session, int $id): string {
        $database = mypark_database();
        $workspace = self::sessionWorkspace($session);
        $user = $session['user'] ?? [];
        $query = $database->prepare('SELECT user_id, role, blocked, password_hash, metadata FROM users WHERE workspace_id = ? AND login_key = ?');
        $query->execute([$workspace, $session['mypark_account_key'] ?? '']);
        $operator = $query->fetch();
        if (!$operator || (int)$operator['user_id'] !== ($user['id'] ?? null) || mypark_account_is_blocked((bool)$operator['blocked'], json_decode($operator['metadata'], true)['blocked_until'] ?? null, time())
            || $operator['role'] !== ($user['role'] ?? null) || !in_array($operator['role'], ['admin', 'superadmin'], true)
            || !account_login_matches_password($session, $operator['password_hash'])) {
            throw new RuntimeException('Account photo unavailable.', 403);
        }

        $query = $database->prepare('SELECT bytes FROM user_photo_parts WHERE workspace_id = ? AND user_id = ? ORDER BY part_number');
        $query->execute([$workspace, $id]);
        $parts = $query->fetchAll(PDO::FETCH_COLUMN);
        if ($parts) return implode('', $parts);

        $query = $database->prepare("SELECT JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.photo')) FROM users WHERE workspace_id = ? AND user_id = ?");
        $query->execute([$workspace, $id]);
        return $query->fetchColumn() ?: '';
    }

    /** Read committed parking records without taking the workspace write lock. */
    public static function readParkingState(array $session, bool $withPhotos = true): array {
        $database = mypark_database();
        $workspace = self::sessionWorkspace($session);
        $collections = ['users', 'lots', 'bookings','business_rules'];
        $user = $session['user'];
        $key = $session['mypark_account_key'] ?? null;

        // A consistent read also covers any multipart records loaded separately.
        $database->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $database->beginTransaction();
        try {
            $data = self::load($database, $workspace, $withPhotos ? $collections : ['users', 'bookings'], $key);
            if (!$withPhotos) $data['lots'] = mypark_table_load($database, $workspace, 'lots');
            self::$records['business_rules']=$data['business_rules'] ?? [];
            $accounts = $data['users'] ?? [];
            if ($key !== null && ($accounts[$key]['id'] ?? null) !== $user['id']) {
                $accounts = self::load($database, $workspace, ['users'])['users'] ?? [];
            }
            foreach ($accounts as $account) {
                if ($account['id'] === $user['id'] && $account['role'] === $user['role'] && !$account['blocked']
                    && account_login_matches_password($session, $account['password'])) {
                    $database->commit();
                    return ['role' => $account['role'], 'account_id' => $account['id'], 'workspace' => $workspace,
                        'lots' => array_values($data['lots'] ?? []),
                        'bookings' => $data['bookings'] ?? []];
                }
            }
            throw new RuntimeException('Your account is no longer available. Please sign in again.', 403);
        } finally {
            if ($database->inTransaction()) $database->rollBack();
        }
    }

    private static function load(PDO $database, string $workspace, array $collections = [], ?string $accountKey = null): array {
        $data = $collections ? [] : mypark_table_load($database, $workspace, 'workspace_counters');
        foreach ($collections ?: self::COLLECTIONS as $collection) {
            try {
                $rows = $collection === 'users'
                    ? mypark_users_load($database, $workspace, $accountKey)
                    : mypark_collection_load($database, $workspace, $collection);
            } catch (PDOException $error) {
                if ($collection !== 'reviews' || (int)($error->errorInfo[1] ?? 0) !== 1932) throw $error;
                self::$reviewsAvailable = false;
                error_log('MyPark reviews unavailable: MariaDB cannot open the reviews table (1932).');
                continue;
            }
            if ($rows) $data[$collection] = $rows;
        }
        return $data;
    }

    private static function save(PDO $database, array $original): void {
        if (self::$records === $original) return;
        $workspace = self::$workspaceId;
        mypark_users_save($database, $workspace, $original['users'] ?? [], self::$records['users'] ?? []);
        foreach (self::COLLECTIONS as $collection) {
            if ($collection === 'users') continue;
            if ($collection === 'reviews' && !self::reviewsAvailable()) {
                if (isset(self::$records['reviews']) && self::$records['reviews'] !== ($original['reviews'] ?? [])) {
                    throw new RuntimeException('Review write attempted while the reviews table is unavailable.');
                }
                continue;
            }
            mypark_collection_save($database, $workspace, $collection, $original[$collection] ?? [], self::$records[$collection] ?? []);
        }
        mypark_archive_payments($database, $workspace, $original, self::$records);
        $keys = array_fill_keys(MYPARK_WORKSPACE_COUNTERS, true);
        mypark_table_save($database, $workspace, 'workspace_counters',
            array_intersect_key($original, $keys), array_intersect_key(self::$records, $keys));
    }
}
