<?php
defined('WP_UNINSTALL_PLUGIN') || exit;

require_once __DIR__ . '/src/Wissel.php';
delete_option('klusmaat_updates');
delete_option('klusmaat_updates_proef');
\Klusmaat\Updates\Wissel::opruimen();
