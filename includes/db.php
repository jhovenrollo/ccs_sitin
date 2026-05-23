<?php
date_default_timezone_set('Asia/Manila');
define('DB_FILE', __DIR__ . '/../data/ccs_sitin.db');

function getDB(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dir = dirname(DB_FILE);
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        $pdo = new PDO('sqlite:' . DB_FILE);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        initDB($pdo);
    }
    return $pdo;
}

function initDB(PDO $pdo): void {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS students (
            id TEXT PRIMARY KEY,
            lastname TEXT NOT NULL,
            firstname TEXT NOT NULL,
            middlename TEXT DEFAULT '',
            email TEXT UNIQUE NOT NULL,
            course TEXT NOT NULL,
            level TEXT NOT NULL,
            password TEXT NOT NULL,
            address TEXT NOT NULL,
            registered_at TEXT NOT NULL,
            sitin_count INTEGER DEFAULT 0,
            remaining_sessions INTEGER DEFAULT 30,
            profile_picture TEXT DEFAULT NULL
        );

        CREATE TABLE IF NOT EXISTS sitin_logs (
            id TEXT PRIMARY KEY,
            student_id TEXT NOT NULL,
            student_name TEXT NOT NULL,
            time_in TEXT NOT NULL,
            time_out TEXT DEFAULT NULL,
            purpose TEXT DEFAULT NULL,
            lab TEXT DEFAULT NULL,
            FOREIGN KEY (student_id) REFERENCES students(id)
        );

        CREATE TABLE IF NOT EXISTS announcements (
            id TEXT PRIMARY KEY,
            title TEXT NOT NULL,
            content TEXT NOT NULL,
            posted_at TEXT NOT NULL
        );

        CREATE TABLE IF NOT EXISTS reservations (
            id TEXT PRIMARY KEY,
            student_id TEXT NOT NULL,
            lab TEXT NOT NULL,
            computer INTEGER NOT NULL,
            purpose TEXT NOT NULL,
            requested_at TEXT NOT NULL,
            status TEXT DEFAULT 'pending',
            FOREIGN KEY (student_id) REFERENCES students(id)
        );

        CREATE TABLE IF NOT EXISTS feedback (
            id TEXT PRIMARY KEY,
            student_id TEXT NOT NULL,
            rating INTEGER NOT NULL,
            comment TEXT NOT NULL,
            submitted_at TEXT NOT NULL,
            FOREIGN KEY (student_id) REFERENCES students(id)
        );
    ");

    // Migrations — safe to run repeatedly
    $migrations = [
        "ALTER TABLE students ADD COLUMN profile_picture TEXT DEFAULT NULL",
        "ALTER TABLE sitin_logs ADD COLUMN purpose TEXT DEFAULT NULL",
        "ALTER TABLE sitin_logs ADD COLUMN lab TEXT DEFAULT NULL",
        "ALTER TABLE sitin_logs ADD COLUMN computer INTEGER DEFAULT NULL",
        "ALTER TABLE reservations ADD COLUMN time_slot_start TEXT DEFAULT NULL",
        "ALTER TABLE reservations ADD COLUMN time_slot_end TEXT DEFAULT NULL",
        "ALTER TABLE students ADD COLUMN points INTEGER DEFAULT 0",
        "CREATE TABLE IF NOT EXISTS rewards_log (
            id TEXT PRIMARY KEY,
            student_id TEXT NOT NULL,
            points INTEGER NOT NULL,
            reason TEXT NOT NULL,
            awarded_at TEXT NOT NULL,
            FOREIGN KEY (student_id) REFERENCES students(id)
        )",
        "CREATE TABLE IF NOT EXISTS notifications (
            id TEXT PRIMARY KEY,
            student_id TEXT NOT NULL,
            type TEXT NOT NULL,
            title TEXT NOT NULL,
            body TEXT NOT NULL,
            is_read INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL,
            ref_id TEXT DEFAULT NULL
        )",
    ];
    foreach ($migrations as $sql) {
        try { $pdo->exec($sql); } catch (PDOException $e) { /* column already exists */ }
    }
}

function getUploadsDir(): string {
    $dir = __DIR__ . '/../uploads/avatars';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    return $dir;
}