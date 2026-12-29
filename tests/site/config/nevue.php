<?php

declare(strict_types=1);

// The tests write the settings they need to this file.
$settings = CRAFT_BASE_PATH . '/storage/nevue-settings.json';

return is_file($settings) ? json_decode((string)file_get_contents($settings), true) : [];
