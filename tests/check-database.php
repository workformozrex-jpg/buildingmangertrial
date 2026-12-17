<?php

// Run before booting the app. Never clear an existing schema, even in test mode.
if (getenv('APP_ENV') !== 'testing' || getenv('DB_HOST') !== '127.0.0.1'
    || getenv('DB_DATABASE') !== 'building_manager_test' || getenv('DB_USERNAME') !== 'bm_test') {
    throw new RuntimeException('Unexpected test database settings.');
}

$dsn = 'mysql:host=127.0.0.1;port='.getenv('DB_PORT').';dbname=building_manager_test';
for ($attempt = 0; ; $attempt++) {
    try {
        $db = new PDO($dsn, 'bm_test', getenv('DB_PASSWORD'), [PDO::ATTR_TIMEOUT => 2]);
        break;
    } catch (PDOException $e) {
        if ($attempt >= 59 || !in_array((int) ($e->errorInfo[1] ?? $e->getCode()), [2002, 2006, 2013], true)) {
            throw $e;
        }
        sleep(1);
    }
}
if ($db->query('SHOW TABLES')->fetchColumn() !== false) {
    throw new RuntimeException('Refusing to use a nonempty database. Start a new disposable test server.');
}
