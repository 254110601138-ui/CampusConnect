<?php
/**
 * Backward-compatible configuration shim.
 *
 * The project now uses config/config.php (the lecturer's Database class).
 * This file creates NO PDO connection, stores NO credentials, and exposes NO
 * technical errors. Including it only loads the Database class definition,
 * so it cannot create a duplicate database connection.
 */
require_once __DIR__ . "/config.php";
