<?php
const RECLUB_LOGIN_THROTTLE_WINDOW_SECONDS = 900;
const RECLUB_LOGIN_THROTTLE_THRESHOLD = 5;
const RECLUB_LOGIN_THROTTLE_MAX_DELAY_SECONDS = 60;
const RECLUB_LOGIN_THROTTLE_MAX_BUCKETS = 4096;
const RECLUB_LOGIN_THROTTLE_RESERVATION_TTL_SECONDS = 300;

function reclub_verify_login_password(string $password, ?string $storedHash): bool
{
    // Keep the dummy hash at the same algorithm and cost as PASSWORD_DEFAULT for this deployment.
    $dummyHash = '$2y$10$c1NXWsqdPjDJLM9btrMqhuboPuMtF/GSaEg7FkWKjRct8x04wU41O';
    $passwordMatches = password_verify($password, $storedHash ?? $dummyHash);

    return $storedHash !== null && $passwordMatches;
}

function reclub_login_throttle_storage_directory(): string
{
    $applicationPath = realpath(__DIR__) ?: __DIR__;
    if (DIRECTORY_SEPARATOR === "\\") {
        $storageRoot = getenv("LOCALAPPDATA");
        if (!is_string($storageRoot) || trim($storageRoot) === "" || !is_dir($storageRoot)) {
            throw new RuntimeException("A private persistent login throttle directory is unavailable.");
        }
    } else {
        $storageRoot = getenv("XDG_STATE_HOME");
        if (!is_string($storageRoot) || trim($storageRoot) === "") {
            $homeDirectory = getenv("HOME");
            if (!is_string($homeDirectory) || trim($homeDirectory) === "") {
                throw new RuntimeException("A private persistent login throttle directory is unavailable.");
            }
            $storageRoot = rtrim($homeDirectory, DIRECTORY_SEPARATOR)
                . DIRECTORY_SEPARATOR
                . ".local"
                . DIRECTORY_SEPARATOR
                . "state";
        }
        if (!str_starts_with($storageRoot, DIRECTORY_SEPARATOR)) {
            throw new RuntimeException("The login throttle state directory must be an absolute path.");
        }
    }

    $storageRoot = realpath($storageRoot) ?: $storageRoot;
    $storageDirectory = rtrim($storageRoot, DIRECTORY_SEPARATOR)
        . DIRECTORY_SEPARATOR
        . "ReClub"
        . DIRECTORY_SEPARATOR
        . "login-throttle-"
        . substr(hash("sha256", $applicationPath), 0, 16);
    $documentRoot = $_SERVER["DOCUMENT_ROOT"] ?? "";
    if (is_string($documentRoot) && $documentRoot !== "") {
        $resolvedDocumentRoot = realpath($documentRoot);
        if ($resolvedDocumentRoot !== false) {
            $documentRootPrefix = rtrim(str_replace("\\", "/", $resolvedDocumentRoot), "/") . "/";
            $storageDirectoryPath = str_replace("\\", "/", $storageDirectory) . "/";
            if (DIRECTORY_SEPARATOR === "\\") {
                $documentRootPrefix = strtolower($documentRootPrefix);
                $storageDirectoryPath = strtolower($storageDirectoryPath);
            }
            if (strpos($storageDirectoryPath, $documentRootPrefix) === 0) {
                throw new RuntimeException("Login throttle storage must be outside the document root.");
            }
        }
    }

    return $storageDirectory;
}

function reclub_login_throttle_normalize_address(string $address): string
{
    if (filter_var($address, FILTER_VALIDATE_IP) === false) {
        throw new RuntimeException("A valid client IP address is required for login throttling.");
    }

    $packedAddress = inet_pton($address);
    if ($packedAddress === false) {
        throw new RuntimeException("Unable to normalize the client IP address.");
    }

    if (strlen($packedAddress) === 16) {
        $packedAddress = substr($packedAddress, 0, 8) . str_repeat("\0", 8);
    }

    return bin2hex($packedAddress);
}

function reclub_login_throttle_prepare_directory(string $directory): void
{
    if (is_link($directory)) {
        throw new RuntimeException("The login throttle storage directory must not be a symbolic link.");
    }

    if (!is_dir($directory)) {
        $mkdirWarning = null;
        set_error_handler(
            static function (int $severity, string $message, string $file, int $line) use (&$mkdirWarning): bool {
                if ($severity !== E_WARNING) {
                    return false;
                }

                $mkdirWarning = $message . " in " . $file . ":" . $line;
                return true;
            }
        );

        try {
            $created = mkdir($directory, 0700, true);
        } finally {
            restore_error_handler();
        }

        if (!$created && !is_dir($directory)) {
            $details = $mkdirWarning ?? "mkdir returned false without a PHP warning";
            error_log("ReClub login throttle directory creation failed for " . $directory . ": " . $details);
            throw new RuntimeException("Unable to create the login throttle storage directory.");
        }
    }

    if (is_link($directory) || !is_dir($directory)) {
        throw new RuntimeException("The login throttle storage directory is not safe.");
    }

    if (DIRECTORY_SEPARATOR !== "\\" && !chmod($directory, 0700)) {
        throw new RuntimeException("Unable to restrict access to the login throttle storage directory.");
    }
}

function reclub_login_throttle_load_secret(string $directory): string
{
    $path = $directory . DIRECTORY_SEPARATOR . "secret.key";
    if (is_link($path)) {
        throw new RuntimeException("The login throttle secret must not be a symbolic link.");
    }
    if (!is_file($path)) {
        throw new RuntimeException("Unable to access the login throttle secret.");
    }

    $secret = file_get_contents($path);
    if (!is_string($secret) || preg_match("/\\A[a-f0-9]{64}\\z/", $secret) !== 1) {
        throw new RuntimeException("The login throttle secret is invalid.");
    }

    return $secret;
}

function reclub_login_throttle_create_secret(string $directory): string
{
    $path = $directory . DIRECTORY_SEPARATOR . "secret.key";
    $secret = bin2hex(random_bytes(32));
    $handle = @fopen($path, "x+b");
    if ($handle === false) {
        throw new RuntimeException("Unable to initialize login throttle storage.");
    }

    try {
        if (fwrite($handle, $secret) !== strlen($secret) || !fflush($handle)) {
            throw new RuntimeException("Unable to initialize login throttle storage.");
        }
    } finally {
        fclose($handle);
    }

    if (DIRECTORY_SEPARATOR !== "\\" && !chmod($path, 0600)) {
        throw new RuntimeException("Unable to restrict access to the login throttle secret.");
    }

    return $secret;
}

function reclub_login_throttle_empty_state(): array
{
    return [
        "version" => 2,
        "ip_attempts" => [],
        "identity_attempts" => [],
        "pending" => [],
    ];
}

function reclub_login_throttle_load_state(string $path): array
{
    if (!is_file($path)) {
        throw new RuntimeException("The login throttle state is missing.");
    }
    if (is_link($path)) {
        throw new RuntimeException("The login throttle state must not be a symbolic link.");
    }

    $contents = file_get_contents($path);
    if (!is_string($contents) || $contents === "") {
        throw new RuntimeException("The login throttle state is unavailable.");
    }

    $state = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
    if (
        !is_array($state)
        || !in_array($state["version"] ?? null, [1, 2], true)
        || !isset($state["ip_attempts"], $state["identity_attempts"])
        || !is_array($state["ip_attempts"])
        || !is_array($state["identity_attempts"])
    ) {
        throw new RuntimeException("The login throttle state is invalid.");
    }

    foreach (["ip_attempts", "identity_attempts"] as $group) {
        foreach ($state[$group] as $key => $record) {
            if (
                !is_string($key)
                || preg_match("/\\A[a-f0-9]{64}\\z/", $key) !== 1
                || !is_array($record)
                || !isset($record["failures"], $record["last_failure"], $record["blocked_until"])
                || !is_int($record["failures"])
                || !is_int($record["last_failure"])
                || !is_int($record["blocked_until"])
                || $record["failures"] < 1
            ) {
                throw new RuntimeException("The login throttle state contains an invalid entry.");
            }
        }
    }

    if ($state["version"] === 1) {
        $state["pending"] = [];
        $state["version"] = 2;
    } elseif (!isset($state["pending"]) || !is_array($state["pending"])) {
        throw new RuntimeException("The login throttle state contains invalid reservations.");
    }

    foreach ($state["pending"] as $token => $reservation) {
        if (
            !is_string($token)
            || preg_match("/\\A[a-f0-9]{64}\\z/", $token) !== 1
            || !is_array($reservation)
            || !isset($reservation["ip_key"], $reservation["identity_key"], $reservation["created_at"])
            || !is_string($reservation["ip_key"])
            || preg_match("/\\A[a-f0-9]{64}\\z/", $reservation["ip_key"]) !== 1
            || !is_string($reservation["identity_key"])
            || preg_match("/\\A[a-f0-9]{64}\\z/", $reservation["identity_key"]) !== 1
            || !is_int($reservation["created_at"])
        ) {
            throw new RuntimeException("The login throttle state contains an invalid reservation.");
        }
    }

    return $state;
}

function reclub_login_throttle_prune_entries(array &$entries, int $now): bool
{
    $changed = false;
    foreach ($entries as $key => $record) {
        if (
            $record["last_failure"] < $now - RECLUB_LOGIN_THROTTLE_WINDOW_SECONDS
            && $record["blocked_until"] <= $now
        ) {
            unset($entries[$key]);
            $changed = true;
        }
    }

    if (count($entries) > RECLUB_LOGIN_THROTTLE_MAX_BUCKETS) {
        uasort(
            $entries,
            static fn (array $left, array $right): int => $left["last_failure"] <=> $right["last_failure"]
        );
        $entries = array_slice($entries, -RECLUB_LOGIN_THROTTLE_MAX_BUCKETS, null, true);
        $changed = true;
    }

    return $changed;
}

function reclub_login_throttle_prune_reservations(array &$reservations, int $now): bool
{
    $changed = false;
    foreach ($reservations as $token => $reservation) {
        if ($reservation["created_at"] < $now - RECLUB_LOGIN_THROTTLE_RESERVATION_TTL_SECONDS) {
            unset($reservations[$token]);
            $changed = true;
        }
    }

    return $changed;
}

function reclub_login_throttle_save_marker(string $path): void
{
    if (is_link($path)) {
        throw new RuntimeException("The login throttle marker must not be a symbolic link.");
    }

    $contents = "reclub-login-throttle-v1";
    $handle = @fopen($path, "x+b");
    if ($handle === false) {
        throw new RuntimeException("Unable to initialize login throttle storage marker.");
    }

    try {
        if (fwrite($handle, $contents) !== strlen($contents) || !fflush($handle)) {
            throw new RuntimeException("Unable to initialize login throttle storage marker.");
        }
    } finally {
        fclose($handle);
    }

    if (DIRECTORY_SEPARATOR !== "\\" && !chmod($path, 0600)) {
        throw new RuntimeException("Unable to restrict access to the login throttle marker.");
    }
}

function reclub_login_throttle_load_store(string $directory): array
{
    $secretPath = $directory . DIRECTORY_SEPARATOR . "secret.key";
    $statePath = $directory . DIRECTORY_SEPARATOR . "state.json";
    $markerPath = dirname($directory)
        . DIRECTORY_SEPARATOR
        . basename($directory)
        . ".initialized";

    foreach ([$secretPath, $statePath, $markerPath] as $path) {
        if (is_link($path)) {
            throw new RuntimeException("Login throttle storage files must not be symbolic links.");
        }
    }

    clearstatcache(true, $secretPath);
    clearstatcache(true, $statePath);
    clearstatcache(true, $markerPath);
    $secretExists = file_exists($secretPath);
    $stateExists = file_exists($statePath);
    $markerExists = file_exists($markerPath);

    if (!$markerExists) {
        if ($secretExists || $stateExists) {
            throw new RuntimeException("Login throttle storage is missing its initialization marker.");
        }

        $secret = reclub_login_throttle_create_secret($directory);
        $state = reclub_login_throttle_empty_state();
        reclub_login_throttle_save_state($statePath, $state);
        reclub_login_throttle_save_marker($markerPath);
        return [$secret, $state, true];
    }

    if (!is_file($markerPath) || file_get_contents($markerPath) !== "reclub-login-throttle-v1") {
        throw new RuntimeException("The login throttle initialization marker is invalid.");
    }
    if (!$secretExists || !$stateExists) {
        throw new RuntimeException("Login throttle state or secret is missing.");
    }

    return [
        reclub_login_throttle_load_secret($directory),
        reclub_login_throttle_load_state($statePath),
        false,
    ];
}

function reclub_login_throttle_reservation_count(array $reservations, string $key, string $field): int
{
    $count = 0;
    foreach ($reservations as $reservation) {
        if ($reservation[$field] === $key) {
            $count++;
        }
    }

    return $count;
}

function reclub_login_throttle_add_failure(array &$state, string $ipKey, string $identityKey, int $now): void
{
    foreach ([
        "ip_attempts" => $ipKey,
        "identity_attempts" => $identityKey,
    ] as $group => $key) {
        $record = $state[$group][$key] ?? [
            "failures" => 0,
            "last_failure" => 0,
            "blocked_until" => 0,
        ];
        if ($record["last_failure"] < $now - RECLUB_LOGIN_THROTTLE_WINDOW_SECONDS) {
            $record = [
                "failures" => 0,
                "last_failure" => 0,
                "blocked_until" => 0,
            ];
        }

        $record["failures"]++;
        $record["last_failure"] = $now;
        if ($record["failures"] >= RECLUB_LOGIN_THROTTLE_THRESHOLD) {
            $exponent = min($record["failures"] - RECLUB_LOGIN_THROTTLE_THRESHOLD, 6);
            $delay = min(2 ** $exponent, RECLUB_LOGIN_THROTTLE_MAX_DELAY_SECONDS);
            $record["blocked_until"] = max($record["blocked_until"], $now + $delay);
        }
        $state[$group][$key] = $record;
    }
}

function reclub_login_throttle_access(
    string $action,
    string $subject,
    ?string $remoteAddress = null,
    ?string $storageDirectory = null,
    ?int $now = null
): ?string {
    if (!in_array($action, ["reserve", "failure", "success", "cancel"], true)) {
        throw new InvalidArgumentException("Invalid login throttle action.");
    }

    $now = $now ?? time();
    if ($action === "reserve") {
        $remoteAddress = $remoteAddress ?? ($_SERVER["REMOTE_ADDR"] ?? "");
        if (!is_string($remoteAddress)) {
            throw new RuntimeException("A valid client IP address is required for login throttling.");
        }
        $normalizedAddress = reclub_login_throttle_normalize_address($remoteAddress);
        $normalizedUsername = function_exists("mb_strtolower")
            ? mb_strtolower(trim($subject), "UTF-8")
            : strtolower(trim($subject));
    } elseif (preg_match("/\\A[a-f0-9]{64}\\z/", $subject) !== 1) {
        throw new InvalidArgumentException("Invalid login throttle reservation.");
    }

    $storageDirectory = $storageDirectory ?? reclub_login_throttle_storage_directory();
    reclub_login_throttle_prepare_directory($storageDirectory);

    $lockPath = $storageDirectory . DIRECTORY_SEPARATOR . "state.lock";
    if (is_link($lockPath)) {
        throw new RuntimeException("The login throttle lock must not be a symbolic link.");
    }
    $lock = @fopen($lockPath, "c+b");
    if ($lock === false) {
        throw new RuntimeException("Unable to open login throttle storage.");
    }

    if (DIRECTORY_SEPARATOR !== "\\" && !chmod($lockPath, 0600)) {
        fclose($lock);
        throw new RuntimeException("Unable to restrict access to login throttle storage.");
    }

    if (!flock($lock, LOCK_EX)) {
        fclose($lock);
        throw new RuntimeException("Unable to lock login throttle storage.");
    }

    try {
        [$secret, $state, $initialized] = reclub_login_throttle_load_store($storageDirectory);
        $statePath = $storageDirectory . DIRECTORY_SEPARATOR . "state.json";
        $stateChanged = $initialized;
        $stateChanged = reclub_login_throttle_prune_entries($state["ip_attempts"], $now) || $stateChanged;
        $stateChanged = reclub_login_throttle_prune_entries($state["identity_attempts"], $now) || $stateChanged;
        $stateChanged = reclub_login_throttle_prune_reservations($state["pending"], $now) || $stateChanged;

        if ($action === "reserve") {
            $ipKey = hash_hmac("sha256", "ip\0" . $normalizedAddress, $secret);
            $identityKey = hash_hmac(
                "sha256",
                "identity\0" . $normalizedAddress . "\0" . $normalizedUsername,
                $secret
            );
            $blocked = max(
                $state["ip_attempts"][$ipKey]["blocked_until"] ?? 0,
                $state["identity_attempts"][$identityKey]["blocked_until"] ?? 0
            ) > $now;
            $ipFailures = $state["ip_attempts"][$ipKey]["failures"] ?? 0;
            $identityFailures = $state["identity_attempts"][$identityKey]["failures"] ?? 0;
            $ipPending = reclub_login_throttle_reservation_count($state["pending"], $ipKey, "ip_key");
            $identityPending = reclub_login_throttle_reservation_count(
                $state["pending"],
                $identityKey,
                "identity_key"
            );
            $ipCapacityReached = $ipFailures + $ipPending >= RECLUB_LOGIN_THROTTLE_THRESHOLD
                && !($ipFailures >= RECLUB_LOGIN_THROTTLE_THRESHOLD && $ipPending === 0);
            $identityCapacityReached = $identityFailures + $identityPending >= RECLUB_LOGIN_THROTTLE_THRESHOLD
                && !($identityFailures >= RECLUB_LOGIN_THROTTLE_THRESHOLD && $identityPending === 0);

            if (
                $blocked
                || $ipCapacityReached
                || $identityCapacityReached
            ) {
                if ($stateChanged) {
                    reclub_login_throttle_save_state($statePath, $state);
                }
                return null;
            }

            $token = bin2hex(random_bytes(32));
            $state["pending"][$token] = [
                "ip_key" => $ipKey,
                "identity_key" => $identityKey,
                "created_at" => $now,
            ];
            $stateChanged = true;
        } else {
            if (!isset($state["pending"][$subject])) {
                throw new RuntimeException("The login throttle reservation is missing or expired.");
            }
            $reservation = $state["pending"][$subject];
            unset($state["pending"][$subject]);
            if ($action === "failure") {
                reclub_login_throttle_add_failure(
                    $state,
                    $reservation["ip_key"],
                    $reservation["identity_key"],
                    $now
                );
            } elseif ($action === "success") {
                unset($state["identity_attempts"][$reservation["identity_key"]]);
            }
            $stateChanged = true;
        }

        if ($stateChanged) {
            reclub_login_throttle_save_state($statePath, $state);
        }
        return $action === "reserve" ? $token : null;
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

function reclub_login_throttle_save_state(string $path, array $state): void
{
    if (is_link($path)) {
        throw new RuntimeException("The login throttle state must not be a symbolic link.");
    }
    $contents = json_encode($state, JSON_THROW_ON_ERROR);
    $handle = @fopen($path, "c+b");
    if ($handle === false) {
        throw new RuntimeException("Unable to write login throttle storage.");
    }

    try {
        if (!flock($handle, LOCK_EX)) {
            throw new RuntimeException("Unable to lock login throttle state.");
        }
        if (!ftruncate($handle, 0) || rewind($handle) === false) {
            throw new RuntimeException("Unable to update login throttle state.");
        }

        $written = fwrite($handle, $contents);
        if ($written !== strlen($contents) || !fflush($handle)) {
            throw new RuntimeException("Unable to persist login throttle state.");
        }
    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
    }

    if (DIRECTORY_SEPARATOR !== "\\" && !chmod($path, 0600)) {
        throw new RuntimeException("Unable to restrict access to login throttle state.");
    }
}

function reclub_login_throttle_reserve(string $username): ?string
{
    return reclub_login_throttle_access("reserve", $username);
}

function reclub_login_throttle_finish(string $reservation, bool $failed): void
{
    reclub_login_throttle_access($failed ? "failure" : "success", $reservation);
}

function reclub_login_throttle_cancel(string $reservation): void
{
    reclub_login_throttle_access("cancel", $reservation);
}
