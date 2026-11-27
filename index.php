<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Optional: LOCALHOST_PK_MYWORK_KEY in this folder's .env (only if not already in the environment)
$envFile = __DIR__ . '/.env';
if ((getenv('LOCALHOST_PK_MYWORK_KEY') === false || getenv('LOCALHOST_PK_MYWORK_KEY') === '') && is_readable($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        if (!str_contains($line, '=')) {
            continue;
        }
        [$k, $v] = explode('=', $line, 2);
        $k = trim($k);
        $v = trim($v);
        if ($v !== '' && ($v[0] === '"' || $v[0] === "'")) {
            $v = trim($v, $v[0]);
        }
        if ($k === 'LOCALHOST_PK_MYWORK_KEY' && $v !== '') {
            putenv($k . '=' . $v);
            $_ENV[$k] = $v;
        }
    }
}

// Or set LOCALHOST_PK_MYWORK_KEY in the real environment (e.g. docker-compose). Falls back for local use only.
$myworkGateSecret = getenv('LOCALHOST_PK_MYWORK_KEY');
if ($myworkGateSecret === false || $myworkGateSecret === '') {
    $myworkGateSecret = 'local-dev';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $redirectPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if (!is_string($redirectPath) || $redirectPath === '') {
        $redirectPath = '/';
    }

    if (isset($_POST['lock_mywork'])) {
        unset($_SESSION['localhost_pk_mywork_unlocked'], $_SESSION['localhost_pk_unlock_flash']);
        header('Location: ' . $redirectPath, true, 303);
        exit;
    }

    if (isset($_POST['unlock_mywork'])) {
        unset($_SESSION['localhost_pk_unlock_flash']);
        $candidate = isset($_POST['mywork_secret']) ? (string) $_POST['mywork_secret'] : '';
        if (hash_equals($myworkGateSecret, $candidate)) {
            $_SESSION['localhost_pk_mywork_unlocked'] = true;
        } else {
            $_SESSION['localhost_pk_unlock_flash'] = 'That secret was not recognised.';
        }
        header('Location: ' . $redirectPath, true, 303);
        exit;
    }
}

$myworkVisible = !empty($_SESSION['localhost_pk_mywork_unlocked']);
$unlockFlash = isset($_SESSION['localhost_pk_unlock_flash']) ? (string) $_SESSION['localhost_pk_unlock_flash'] : '';
unset($_SESSION['localhost_pk_unlock_flash']);

$excludeDirs = ['.', '..', 'localhost.pk', 'moodledata', 'yii1119', 'phpmyadmin4.pk', 'phpmyadmin5.pk', 'phpmyadmin6.pk', 'sphinx.pk','teampass_secure_key'];

$projectsRoot = dirname(dirname(__DIR__));
$myworkPath = dirname(__DIR__);
$yiiPath = $projectsRoot . DIRECTORY_SEPARATOR . 'yii';
$workPath = $projectsRoot . DIRECTORY_SEPARATOR . 'work';

$listProjects = static function (string $basePath) use ($excludeDirs): array {
    if (!is_dir($basePath) || !is_readable($basePath)) {
        return [];
    }
    $names = array_filter(scandir($basePath), static function (string $dir) use ($basePath, $excludeDirs): bool {
        return $dir !== '.' && $dir !== '..' && is_dir($basePath . '/' . $dir) && !in_array($dir, $excludeDirs, true);
    });
    sort($names, SORT_STRING | SORT_FLAG_CASE);

    return $names;
};

$projectsByCategory = [
    'mywork' => $listProjects($myworkPath),
    'yii' => is_dir($yiiPath) ? $listProjects($yiiPath) : [],
    'work' => $listProjects($workPath),
];

$myworkHasProjects = $projectsByCategory['mywork'] !== [] || $projectsByCategory['yii'] !== [];

$myWorkDisplayProjects = array_merge($projectsByCategory['mywork'], $projectsByCategory['yii']);
sort($myWorkDisplayProjects, SORT_STRING | SORT_FLAG_CASE);

/** Split folder names: html.* → HTML bucket, everything else unchanged. */
$partitionHtmlProjects = static function (array $projects): array {
    $html = [];
    $other = [];
    foreach ($projects as $project) {
        if (str_starts_with(strtolower($project), 'html')) {
            $html[] = $project;
        } else {
            $other[] = $project;
        }
    }
    sort($html, SORT_STRING | SORT_FLAG_CASE);
    sort($other, SORT_STRING | SORT_FLAG_CASE);

    return ['html' => $html, 'other' => $other];
};

$workPartition = $partitionHtmlProjects($projectsByCategory['work'] ?? []);
$myWorkPartition = $partitionHtmlProjects($myWorkDisplayProjects);

$workHtmlProjects = $workPartition['html'];
$workRegularProjects = $workPartition['other'];
$myWorkHtmlProjects = $myWorkPartition['html'];
$myWorkRegularProjects = $myWorkPartition['other'];

$htmlProjects = array_values(array_unique(array_merge($workHtmlProjects, $myWorkHtmlProjects)));
sort($htmlProjects, SORT_STRING | SORT_FLAG_CASE);

$applications = [
    [
        'name' => 'phpMyAdmin',
        'url' => 'https://phpmyadmin.pk/',
        'icon' => 'bi-database',
    ],
    [
        'name' => 'pgAdmin',
        'url' => 'https://pgadmin.pk/',
        'icon' => 'bi-server',
    ],
    [
        'name' => 'Mailpit',
        'url' => 'https://mailpit.pk/',
        'icon' => 'bi-envelope-open',
    ],
    [
        'name' => 'MailHog',
        'url' => 'https://mailhog.pk/',
        'icon' => 'bi-envelope',
    ],
    [
        'name' => 'sphinix',
        'url' => 'https://sphinx.pk/',
        'icon' => 'bi-search',
    ],
    [
        'name' => 'Site Manager',
        'url' => 'https://sitemanager.pk',
        'icon' => 'bi-gear-wide-connected',
    ],
];

$apacheDocumentRoot = $_SERVER['DOCUMENT_ROOT'] ?? '';
$myworkDocumentRoot = realpath($myworkPath) ?: $myworkPath;
$yiiDocumentRoot = realpath($yiiPath) ?: $yiiPath;
$workDocumentRoot = realpath($workPath) ?: $workPath;

$formatBytes = static function (int|false $bytes): string {
    if ($bytes === false || $bytes < 0) {
        return 'n/a';
    }
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $i = 0;
    $n = (float) $bytes;
    while ($n >= 1024 && $i < count($units) - 1) {
        $n /= 1024;
        $i++;
    }

    return round($n, $i === 0 ? 0 : 2) . ' ' . $units[$i];
};

$diskPath = is_dir($projectsRoot) ? $projectsRoot : (__DIR__);
$diskTotal = @disk_total_space($diskPath);
$diskFree = @disk_free_space($diskPath);
$diskUsed = ($diskTotal !== false && $diskFree !== false) ? ($diskTotal - $diskFree) : false;

$osPretty = '';
if (is_readable('/etc/os-release')) {
    foreach (file('/etc/os-release', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        if (str_starts_with($line, 'PRETTY_NAME=')) {
            $osPretty = trim(substr($line, strlen('PRETTY_NAME=')), " \t\"'");
            break;
        }
    }
}

$phpUser = '';
if (function_exists('posix_geteuid') && function_exists('posix_getpwuid')) {
    $pw = @posix_getpwuid(posix_geteuid());
    if (is_array($pw) && isset($pw['name'])) {
        $phpUser = (string) $pw['name'];
    }
}
if ($phpUser === '') {
    $phpUser = get_current_user() ?: (string) (getenv('USER') ?: getenv('USERNAME') ?: '');
}

$extChecks = ['mysqli', 'pdo_mysql', 'pgsql', 'pdo_pgsql', 'redis', 'curl', 'gd', 'mbstring', 'zip', 'intl', 'opcache', 'openssl', 'soap', 'xml'];
$extensionsStatus = [];
foreach ($extChecks as $ext) {
    $extensionsStatus[$ext] = extension_loaded($ext);
}

$serverInfoRows = [
    'Runtime' => [
        'Web server' => (string) ($_SERVER['SERVER_SOFTWARE'] ?? 'n/a'),
        'PHP version' => phpversion() . ' (' . PHP_SAPI . ')',
        'Zend version' => zend_version(),
        'PHP user' => $phpUser !== '' ? $phpUser : 'n/a',
        'Hostname' => gethostname() ?: 'n/a',
        'OS' => $osPretty !== '' ? $osPretty : php_uname('s') . ' ' . php_uname('r'),
        'Architecture' => php_uname('m'),
        'Server time' => date('Y-m-d H:i:s T'),
        'Timezone' => date_default_timezone_get(),
    ],
    'Request' => [
        'Host' => (string) ($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? 'n/a'),
        'Server name' => (string) ($_SERVER['SERVER_NAME'] ?? 'n/a'),
        'Server address' => (string) ($_SERVER['SERVER_ADDR'] ?? 'n/a'),
        'Server port' => (string) ($_SERVER['SERVER_PORT'] ?? 'n/a'),
        'HTTPS' => ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
            || (isset($_SERVER['REQUEST_SCHEME']) && $_SERVER['REQUEST_SCHEME'] === 'https')) ? 'yes' : 'no',
        'Remote address' => (string) ($_SERVER['REMOTE_ADDR'] ?? 'n/a'),
        'Request URI' => (string) ($_SERVER['REQUEST_URI'] ?? 'n/a'),
        'Script filename' => (string) ($_SERVER['SCRIPT_FILENAME'] ?? __FILE__),
    ],
    'PHP limits' => [
        'memory_limit' => (string) ini_get('memory_limit'),
        'max_execution_time' => (string) ini_get('max_execution_time') . 's',
        'max_input_time' => (string) ini_get('max_input_time') . 's',
        'post_max_size' => (string) ini_get('post_max_size'),
        'upload_max_filesize' => (string) ini_get('upload_max_filesize'),
        'max_file_uploads' => (string) ini_get('max_file_uploads'),
        'display_errors' => ((string) ini_get('display_errors') === '1' || strtolower((string) ini_get('display_errors')) === 'on') ? 'On' : 'Off',
        'Loaded extensions' => (string) count(get_loaded_extensions()),
    ],
    'Disk' => [
        'Path' => $diskPath,
        'Total' => $formatBytes($diskTotal === false ? false : (int) $diskTotal),
        'Used' => $formatBytes($diskUsed === false ? false : (int) $diskUsed),
        'Free' => $formatBytes($diskFree === false ? false : (int) $diskFree),
    ],
    'Projects' => [
        'Work' => (string) count($projectsByCategory['work'] ?? []),
        'My Work' => $myworkVisible ? (string) count($projectsByCategory['mywork'] ?? []) : 'hidden',
        'Yii' => $myworkVisible ? (string) count($projectsByCategory['yii'] ?? []) : 'hidden',
        'HTML bucket' => (string) count($htmlProjects),
    ],
];

$pathsInfo = [
    'Document root (this request)' => $apacheDocumentRoot,
    'Work' => $workDocumentRoot,
];
if ($myworkVisible) {
    $pathsInfo['My Work'] = $myworkDocumentRoot;
    if (is_dir($yiiPath)) {
        $pathsInfo['Yii'] = $yiiDocumentRoot;
    }
}

$dockerBin = is_executable('/usr/bin/docker') ? '/usr/bin/docker' : '';
$dockerSockOk = $dockerBin !== '' && is_readable('/var/run/docker.sock');

$runShell = static function (string $command, int $timeoutSec = 8): string {
    $wrapped = 'timeout ' . max(1, $timeoutSec) . 's ' . $command . ' 2>/dev/null';
    $out = @shell_exec($wrapped);

    return is_string($out) ? trim($out) : '';
};

$parsePortMap = static function (array $ports): array {
    $mapped = [];
    foreach ($ports as $containerPort => $bindings) {
        if (!is_array($bindings) || $bindings === []) {
            $mapped[] = $containerPort . ' (internal)';
            continue;
        }
        foreach ($bindings as $binding) {
            $hostIp = (string) ($binding['HostIp'] ?? '');
            $hostPort = (string) ($binding['HostPort'] ?? '');
            if ($hostPort === '') {
                continue;
            }
            $prefix = ($hostIp === '' || $hostIp === '0.0.0.0' || $hostIp === '::') ? 'localhost' : $hostIp;
            $mapped[] = $prefix . ':' . $hostPort . ' → ' . $containerPort;
        }
    }

    return $mapped !== [] ? $mapped : ['none'];
};

$safeEnv = static function (array $envList): array {
    $out = [];
    foreach ($envList as $line) {
        if (!is_string($line) || !str_contains($line, '=')) {
            continue;
        }
        [$k, $v] = explode('=', $line, 2);
        if ($k === '' || preg_match('/password|secret|token|key|sha256/i', $k)) {
            continue;
        }
        $out[$k] = $v;
    }

    return $out;
};

$inspectContainer = static function (string $name) use ($dockerBin, $runShell): ?array {
    if ($dockerBin === '') {
        return null;
    }
    $raw = $runShell(escapeshellarg($dockerBin) . ' inspect ' . escapeshellarg($name), 6);
    if ($raw === '') {
        return null;
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded) || !isset($decoded[0]) || !is_array($decoded[0])) {
        return null;
    }

    return $decoded[0];
};

$phpContainers = [
    'php-7.1' => ['label' => 'PHP 7.1', 'icon' => 'bi-filetype-php'],
    'php-7.3' => ['label' => 'PHP 7.3', 'icon' => 'bi-filetype-php'],
    'php-8.3' => ['label' => 'PHP 8.3', 'icon' => 'bi-filetype-php'],
    'php-8.4' => ['label' => 'PHP 8.4', 'icon' => 'bi-filetype-php'],
];

$infraServices = [
    'mysql' => [
        'label' => 'MySQL',
        'icon' => 'bi-database',
        'url' => null,
    ],
    'phpmyadmin' => [
        'label' => 'phpMyAdmin (MySQL)',
        'icon' => 'bi-table',
        'url' => 'http://localhost:8081/',
    ],
    'mariadb' => [
        'label' => 'MariaDB',
        'icon' => 'bi-database',
        'url' => null,
    ],
    'phpmyadmin-mariadb' => [
        'label' => 'phpMyAdmin (MariaDB)',
        'icon' => 'bi-table',
        'url' => 'https://phpmyadmin.pk/',
    ],
    'postgres' => [
        'label' => 'PostgreSQL',
        'icon' => 'bi-database-fill',
        'url' => null,
    ],
    'pgadmin' => [
        'label' => 'pgAdmin',
        'icon' => 'bi-server',
        'url' => 'https://pgadmin.pk/',
    ],
    'mailpit' => [
        'label' => 'Mailpit',
        'icon' => 'bi-envelope-open',
        'url' => 'https://mailpit.pk/',
    ],
    'mailhog' => [
        'label' => 'MailHog',
        'icon' => 'bi-envelope',
        'url' => 'https://mailhog.pk/',
    ],
    'sphinx' => [
        'label' => 'Sphinx / Manticore',
        'icon' => 'bi-search',
        'url' => 'https://sphinx.pk/',
    ],
];

$stackCacheFile = sys_get_temp_dir() . '/localhost_pk_stack_info_v1.json';
$stackCacheTtl = 45;
$stackItems = [];
$stackFromCache = false;

if (is_readable($stackCacheFile)) {
    $cacheRaw = file_get_contents($stackCacheFile);
    $cacheData = is_string($cacheRaw) ? json_decode($cacheRaw, true) : null;
    if (
        is_array($cacheData)
        && isset($cacheData['generated_at'], $cacheData['items'])
        && is_array($cacheData['items'])
        && (time() - (int) $cacheData['generated_at']) < $stackCacheTtl
    ) {
        $stackItems = $cacheData['items'];
        $stackFromCache = true;
    }
}

if (!$stackFromCache) {
    $currentPhpVersion = phpversion();
    $currentHostname = gethostname() ?: '';

    foreach ($phpContainers as $containerName => $meta) {
        $inspect = $dockerSockOk ? $inspectContainer($containerName) : null;
        $status = 'missing';
        $image = 'n/a';
        $started = 'n/a';
        $ip = 'n/a';
        $ports = ['none'];
        $details = [];

        if (is_array($inspect)) {
            $status = (string) ($inspect['State']['Status'] ?? 'unknown');
            $image = (string) ($inspect['Config']['Image'] ?? 'n/a');
            $started = (string) ($inspect['State']['StartedAt'] ?? 'n/a');
            $networks = $inspect['NetworkSettings']['Networks'] ?? [];
            if (is_array($networks) && $networks !== []) {
                $firstNet = reset($networks);
                $ip = is_array($firstNet) ? (string) ($firstNet['IPAddress'] ?? 'n/a') : 'n/a';
            }
            $ports = $parsePortMap(is_array($inspect['NetworkSettings']['Ports'] ?? null) ? $inspect['NetworkSettings']['Ports'] : []);
        }

        $runtimeJson = '';
        if ($dockerSockOk && $status === 'running') {
            $phpCode = 'echo json_encode(array('
                . '"version"=>phpversion(),'
                . '"sapi"=>php_sapi_name(),'
                . '"zend"=>zend_version(),'
                . '"memory"=>ini_get("memory_limit"),'
                . '"upload"=>ini_get("upload_max_filesize"),'
                . '"post"=>ini_get("post_max_size"),'
                . '"max_execution_time"=>ini_get("max_execution_time"),'
                . '"extensions"=>count(get_loaded_extensions()),'
                . '"ext_on"=>array_values(array_filter(array("mysqli","pdo_mysql","pgsql","pdo_pgsql","redis","curl","gd","mbstring","zip","intl","opcache","openssl","soap","xml"),"extension_loaded")),'
                . '"hostname"=>gethostname(),'
                . '"os"=>php_uname("s")." ".php_uname("r"),'
                . '"arch"=>php_uname("m"),'
                . '"time"=>date("Y-m-d H:i:s T")'
                . '));';
            $runtimeJson = $runShell(
                escapeshellarg($dockerBin) . ' exec ' . escapeshellarg($containerName) . ' php -r ' . escapeshellarg($phpCode),
                10
            );
        }

        $runtime = json_decode($runtimeJson, true);
        if (!is_array($runtime)) {
            $runtime = [];
        }

        $versionLabel = (string) ($runtime['version'] ?? ($status === 'missing' ? 'not found' : 'n/a'));
        $serving = ($status === 'running' && (
            ($currentHostname !== '' && isset($runtime['hostname']) && (string) $runtime['hostname'] === $currentHostname)
            || (isset($runtime['version']) && (string) $runtime['version'] === $currentPhpVersion && $containerName === 'php-' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION)
        ));

        $summaryBits = array_filter([
            $versionLabel !== 'n/a' && $versionLabel !== 'not found' ? $versionLabel : null,
            $status,
            $serving ? 'serving this site' : null,
        ]);

        $details = [
            'Container' => $containerName,
            'Status' => $status,
            'Image' => $image,
            'Started' => $started,
            'IP' => $ip,
            'Ports' => implode(', ', $ports),
            'PHP version' => (string) ($runtime['version'] ?? 'n/a'),
            'SAPI' => (string) ($runtime['sapi'] ?? 'n/a'),
            'Zend' => (string) ($runtime['zend'] ?? 'n/a'),
            'Hostname' => (string) ($runtime['hostname'] ?? 'n/a'),
            'OS' => (string) ($runtime['os'] ?? 'n/a'),
            'Architecture' => (string) ($runtime['arch'] ?? 'n/a'),
            'memory_limit' => (string) ($runtime['memory'] ?? 'n/a'),
            'upload_max_filesize' => (string) ($runtime['upload'] ?? 'n/a'),
            'post_max_size' => (string) ($runtime['post'] ?? 'n/a'),
            'max_execution_time' => isset($runtime['max_execution_time']) ? (string) $runtime['max_execution_time'] . 's' : 'n/a',
            'Loaded extensions' => (string) ($runtime['extensions'] ?? 'n/a'),
            'Key extensions' => isset($runtime['ext_on']) && is_array($runtime['ext_on']) ? implode(', ', $runtime['ext_on']) : 'n/a',
            'Container time' => (string) ($runtime['time'] ?? 'n/a'),
            'Serving this site' => $serving ? 'yes' : 'no',
        ];

        $stackItems[] = [
            'id' => $containerName,
            'group' => 'php',
            'name' => $meta['label'],
            'icon' => $meta['icon'],
            'status' => $status,
            'summary' => implode(' · ', $summaryBits),
            'url' => null,
            'serving' => $serving,
            'details' => $details,
        ];
    }

    foreach ($infraServices as $containerName => $meta) {
        $inspect = $dockerSockOk ? $inspectContainer($containerName) : null;
        $status = 'missing';
        $image = 'n/a';
        $started = 'n/a';
        $ip = 'n/a';
        $ports = ['none'];
        $env = [];
        $extra = [];

        if (is_array($inspect)) {
            $status = (string) ($inspect['State']['Status'] ?? 'unknown');
            $image = (string) ($inspect['Config']['Image'] ?? 'n/a');
            $started = (string) ($inspect['State']['StartedAt'] ?? 'n/a');
            $networks = $inspect['NetworkSettings']['Networks'] ?? [];
            if (is_array($networks) && $networks !== []) {
                $firstNet = reset($networks);
                $ip = is_array($firstNet) ? (string) ($firstNet['IPAddress'] ?? 'n/a') : 'n/a';
            }
            $ports = $parsePortMap(is_array($inspect['NetworkSettings']['Ports'] ?? null) ? $inspect['NetworkSettings']['Ports'] : []);
            $env = $safeEnv(is_array($inspect['Config']['Env'] ?? null) ? $inspect['Config']['Env'] : []);
        }

        if ($dockerSockOk && $status === 'running') {
            if ($containerName === 'mysql') {
                $ver = $runShell(escapeshellarg($dockerBin) . ' exec mysql mysqld --version', 8);
                $extra['Server version'] = $ver !== '' ? $ver : 'n/a';
                $extra['Host (Docker)'] = 'mysql:3306';
                $extra['Host (localhost)'] = 'localhost:3306';
                if (isset($env['MYSQL_DATABASE'])) {
                    $extra['Database'] = $env['MYSQL_DATABASE'];
                }
                if (isset($env['MYSQL_USER'])) {
                    $extra['User'] = $env['MYSQL_USER'];
                }
            } elseif ($containerName === 'postgres') {
                $ver = $runShell(escapeshellarg($dockerBin) . ' exec postgres postgres --version', 8);
                $extra['Server version'] = $ver !== '' ? $ver : 'n/a';
                $extra['Host (Docker)'] = 'postgres:5432';
                $extra['Host (localhost)'] = 'localhost:5432';
                if (isset($env['POSTGRES_DB'])) {
                    $extra['Database'] = $env['POSTGRES_DB'];
                }
                if (isset($env['POSTGRES_USER'])) {
                    $extra['User'] = $env['POSTGRES_USER'];
                }
            } elseif ($containerName === 'phpmyadmin') {
                $ver = $runShell(escapeshellarg($dockerBin) . ' exec phpmyadmin printenv VERSION', 5);
                $extra['phpMyAdmin version'] = $ver !== '' ? $ver : 'n/a';
                $extra['PMA_HOST'] = $env['PMA_HOST'] ?? 'mysql';
                $extra['Web UI'] = 'http://localhost:8081/';
                $extra['Note'] = 'MySQL only (no .pk hostname)';
            } elseif ($containerName === 'mariadb') {
                $ver = $runShell(escapeshellarg($dockerBin) . ' exec mariadb mariadbd --version', 8);
                $extra['Server version'] = $ver !== '' ? $ver : 'n/a';
                $extra['Host (Docker)'] = 'mariadb:3306';
                $extra['Host (localhost)'] = 'localhost:3307';
                if (isset($env['MARIADB_DATABASE'])) {
                    $extra['Database'] = $env['MARIADB_DATABASE'];
                }
                if (isset($env['MARIADB_USER'])) {
                    $extra['User'] = $env['MARIADB_USER'];
                }
            } elseif ($containerName === 'phpmyadmin-mariadb') {
                $ver = $runShell(escapeshellarg($dockerBin) . ' exec phpmyadmin-mariadb printenv VERSION', 5);
                $extra['phpMyAdmin version'] = $ver !== '' ? $ver : 'n/a';
                $extra['PMA_HOST'] = $env['PMA_HOST'] ?? 'mariadb';
                $extra['Web UI'] = 'https://phpmyadmin.pk/';
                $extra['Direct port'] = 'http://localhost:8088/';
            } elseif ($containerName === 'pgadmin') {
                $extra['Default email'] = $env['PGADMIN_DEFAULT_EMAIL'] ?? 'n/a';
                $extra['Python'] = $env['PYTHON_VERSION'] ?? 'n/a';
                $extra['Connect Postgres host'] = 'postgres';
                $extra['Connect Postgres port'] = '5432';
                $extra['Web UI'] = 'https://pgadmin.pk/';
                $extra['Direct port'] = 'http://localhost:8082/';
            } elseif ($containerName === 'mailpit') {
                $extra['SMTP'] = 'mailpit:1025 / localhost:1025';
                $extra['Web UI'] = 'https://mailpit.pk/';
                $extra['Direct port'] = 'http://localhost:8025/';
            } elseif ($containerName === 'mailhog') {
                $extra['SMTP'] = 'mailhog:1025 / localhost:1026';
                $extra['Web UI'] = 'https://mailhog.pk/';
                $extra['Direct port'] = 'http://localhost:8026/';
            } elseif ($containerName === 'sphinx') {
                $ver = $runShell(escapeshellarg($dockerBin) . ' exec sphinx searchd -v', 8);
                $firstLine = $ver !== '' ? strtok($ver, "\n") : 'n/a';
                $extra['Searchd version'] = is_string($firstLine) ? $firstLine : 'n/a';
                $extra['SQL port'] = 'localhost:9306';
                $extra['Binary port'] = 'localhost:9312';
                $extra['Web UI'] = 'https://sphinx.pk/';
            }
        }

        $versionHint = $extra['Server version']
            ?? $extra['phpMyAdmin version']
            ?? $extra['Searchd version']
            ?? ($image !== 'n/a' ? $image : null);
        if (is_string($versionHint) && strlen($versionHint) > 48) {
            $versionHint = substr($versionHint, 0, 45) . '…';
        }

        $summaryBits = array_filter([
            is_string($versionHint) ? $versionHint : null,
            $status,
        ]);

        $details = array_merge([
            'Container' => $containerName,
            'Status' => $status,
            'Image' => $image,
            'Started' => $started,
            'IP' => $ip,
            'Ports' => implode(', ', $ports),
        ], $extra);

        foreach ($env as $k => $v) {
            if (!isset($details[$k])) {
                $details[$k] = $v;
            }
        }

        $stackItems[] = [
            'id' => $containerName,
            'group' => 'service',
            'name' => $meta['label'],
            'icon' => $meta['icon'],
            'status' => $status,
            'summary' => implode(' · ', $summaryBits),
            'url' => $meta['url'],
            'serving' => false,
            'details' => $details,
        ];
    }

    if (!$dockerSockOk) {
        array_unshift($stackItems, [
            'id' => 'docker-unavailable',
            'group' => 'note',
            'name' => 'Docker API',
            'icon' => 'bi-exclamation-triangle',
            'status' => 'unknown',
            'summary' => 'Docker socket unavailable from this PHP process',
            'url' => null,
            'serving' => false,
            'details' => [
                'Note' => 'Stack probes need /var/run/docker.sock (available on php-8.3 / php-8.4). Showing this-request info only.',
            ],
        ]);
    }

    @file_put_contents(
        $stackCacheFile,
        json_encode(['generated_at' => time(), 'items' => $stackItems], JSON_UNESCAPED_SLASHES)
    );
}

$thisRequestDetails = [];
foreach ($serverInfoRows as $section => $rows) {
    foreach ($rows as $label => $value) {
        $thisRequestDetails[$section . ' · ' . $label] = (string) $value;
    }
}
foreach ($pathsInfo as $label => $value) {
    $thisRequestDetails['Paths · ' . $label] = (string) $value;
}
$extOn = [];
$extOff = [];
foreach ($extensionsStatus as $ext => $loaded) {
    if ($loaded) {
        $extOn[] = $ext;
    } else {
        $extOff[] = $ext;
    }
}
$thisRequestDetails['Extensions · on'] = $extOn !== [] ? implode(', ', $extOn) : 'none';
$thisRequestDetails['Extensions · off'] = $extOff !== [] ? implode(', ', $extOff) : 'none';

array_unshift($stackItems, [
    'id' => 'this-request',
    'group' => 'request',
    'name' => 'This request',
    'icon' => 'bi-activity',
    'status' => 'running',
    'summary' => 'PHP ' . phpversion() . ' · ' . (string) ($_SERVER['SERVER_SOFTWARE'] ?? 'web'),
    'url' => 'phpinfo.php',
    'serving' => true,
    'details' => $thisRequestDetails,
]);

$stackByGroup = [
    'request' => [],
    'php' => [],
    'service' => [],
    'note' => [],
];
$missingStackItems = [];
foreach ($stackItems as $item) {
    $group = (string) ($item['group'] ?? 'service');
    $status = (string) ($item['status'] ?? 'unknown');
    if (($group === 'php' || $group === 'service') && $status === 'missing') {
        $missingStackItems[] = $item;
        continue;
    }
    if (!isset($stackByGroup[$group])) {
        $stackByGroup[$group] = [];
    }
    $stackByGroup[$group][] = $item;
}

$stackStatusClass = static function (string $status): string {
    return match ($status) {
        'running' => 'text-bg-success',
        'exited', 'dead', 'missing' => 'text-bg-danger',
        'paused', 'restarting', 'created' => 'text-bg-warning',
        default => 'text-bg-secondary',
    };
};

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Docker Dashboard</title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect fill='%232496ed' width='32' height='32' rx='8'/%3E%3Cpath fill='white' d='M8 12h2v8H8zm4-2h2v10h-2zm4 2h2v8h-2zm4-4h2v12h-2z'/%3E%3C/svg%3E">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <style>
        body {
            background-color: #f8f9fa;
        }
        .sidebar {
            height: 100vh;
            position: fixed;
            width: 250px;
            background: #087762;
            padding-top: 20px;
            overflow-y: auto;
            overflow-x: hidden;
            -webkit-overflow-scrolling: touch;
        }
        .sidebar a {
            color: #ffffff;
            padding: 10px;
            display: block;
            text-decoration: none;
            font-weight: bold;
        }
        .sidebar .submenu a {
            padding-left: 20px;
            font-weight: normal;
        }
        .sidebar a:hover {
            color: #087762;
            background: #f8f9fa;
        }
        .sidebar a.text-white:hover {
            color: #087762 !important;
        }
        .home a:hover {
            color: #087762;
            background: #f8f9fa;
        }
        .content {
            width: 100%;
            margin-left: 270px;
            padding: 20px;
        }
        .search-box {
            margin-bottom: 20px;
        }
        .mywork-gate-fab-wrap {
            position: fixed;
            bottom: 1.25rem;
            right: 1.25rem;
            z-index: 1040;
        }
        .mywork-gate-fab {
            width: 3.25rem;
            height: 3.25rem;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0;
            font-size: 1.35rem;
            box-shadow: 0 0.25rem 0.75rem rgba(0, 0, 0, 0.18);
        }
        .readme-lightbox .modal-dialog {
            max-width: min(960px, calc(100vw - 2rem));
        }
        .readme-lightbox .modal-body {
            padding: 0;
            min-height: 60vh;
        }
        .readme-lightbox iframe {
            display: block;
            width: 100%;
            min-height: 60vh;
            border: 0;
        }
        .stack-summary-card {
            text-align: left;
            border: 1px solid rgba(0, 0, 0, 0.08);
            background: #fff;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }
        .stack-summary-card:hover,
        .stack-summary-card:focus-visible {
            border-color: #087762;
            box-shadow: 0 0.25rem 0.75rem rgba(8, 119, 98, 0.12);
        }
        .stack-summary-card .stack-summary-text {
            color: #6c757d;
            font-size: 0.8125rem;
            line-height: 1.35;
        }
    </style>
    <script>
        function filterItems() {
            let input = document.getElementById('searchInput').value.toLowerCase();
            let items = document.querySelectorAll('.content .card-body a');
            
            items.forEach(item => {
                if (item.textContent.toLowerCase().includes(input)) {
                    item.style.display = '';
                } else {
                    item.style.display = 'none';
                }
            });
        }       
        
        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape' || event.key === 'Backspace') {
                document.getElementById('searchInput').value = '';
                filterItems();
            }
        });

        document.addEventListener("DOMContentLoaded", function() {
            document.querySelectorAll('.sidebar a.js-sidebar-top-toggle[data-bs-toggle="collapse"]').forEach(function (item) {
                item.addEventListener('click', function() {
                    var target = document.querySelector(this.getAttribute('href'));
                    document.querySelectorAll('.sidebar > .collapse').forEach(function (section) {
                        if (section !== target) {
                            section.classList.remove('show');
                        }
                    });
                });
            });
        });
    </script>
</head>
<body>
    <div class="d-flex">
        <nav class="sidebar">
            <a href="https://localhost.pk/" class="d-block text-center p-3 home" style="font-size: 1.5rem;">
                <img src="https://cdn-icons-png.flaticon.com/512/25/25694.png" alt="Home" width="24"> Home
            </a>
            <a class="d-block js-sidebar-top-toggle" data-bs-toggle="collapse" href="#applications" role="button" aria-expanded="false">
                <i class="bi bi-grid-3x3-gap-fill" aria-hidden="true"></i> Applications
            </a>
            <div class="collapse show submenu" id="applications">
                <?php foreach ($applications as $app): ?>
                    <a href="<?= htmlspecialchars($app['url']) ?>" target="_blank" rel="noopener">
                        <i class="bi <?= htmlspecialchars($app['icon']) ?>" aria-hidden="true"></i>
                        <?= htmlspecialchars($app['name']) ?>
                    </a>
                <?php endforeach; ?>
            </div>
            <a class="d-block collapsed js-sidebar-top-toggle" data-bs-toggle="collapse" href="#projects" role="button" aria-expanded="true">
                <img src="https://cdn-icons-png.flaticon.com/512/716/716784.png" alt="Projects" width="20"> Projects
            </a>
            <div class="collapse show submenu" id="projects">
                <?php
                if (!$myworkVisible) {
                    $anySidebar = false;
                    $renderSidebarBucket = static function (string $bucketId, string $label, array $projects): void {
                        ?>
                        <a class="d-flex justify-content-between align-items-center px-3 py-2 small text-white text-decoration-none border-top border-white border-opacity-25" data-bs-toggle="collapse" href="#<?= htmlspecialchars($bucketId, ENT_QUOTES, 'UTF-8') ?>" role="button" aria-expanded="true">
                            <span><?= htmlspecialchars($label) ?></span>
                            <i class="bi bi-chevron-down small opacity-75" aria-hidden="true"></i>
                        </a>
                        <div class="collapse show submenu border-bottom border-white border-opacity-10" id="<?= htmlspecialchars($bucketId, ENT_QUOTES, 'UTF-8') ?>">
                            <?php
                            if ($projects === []) { ?>
                                <span class="d-block px-3 py-2 small text-white-50">No projects</span>
                            <?php } else {
                                foreach ($projects as $project) { ?>
                                    <a href="https://<?= urlencode($project) ?>/" target="_blank" rel="noopener"> 📁 <?= htmlspecialchars($project) ?> </a>
                                <?php }
                            } ?>
                        </div>
                        <?php
                    };
                    if ($workHtmlProjects !== []) {
                        $anySidebar = true;
                        $renderSidebarBucket('sidebar-bucket-html', 'HTML', $workHtmlProjects);
                    }
                    if ($workRegularProjects !== []) {
                        $anySidebar = true;
                        $renderSidebarBucket('sidebar-bucket-work', 'Work', $workRegularProjects);
                    }
                    if (!$anySidebar) { ?>
                        <span class="d-block px-3 py-1 small text-white-50">No project folders found<?= $myworkHasProjects ? ' — use the key (bottom-right)' : '' ?></span>
                    <?php }
                } else {
                    $renderSidebarBucket = static function (string $bucketId, string $label, array $projects): void {
                        ?>
                        <a class="d-flex justify-content-between align-items-center px-3 py-2 small text-white text-decoration-none border-top border-white border-opacity-25" data-bs-toggle="collapse" href="#<?= htmlspecialchars($bucketId, ENT_QUOTES, 'UTF-8') ?>" role="button" aria-expanded="true">
                            <span><?= htmlspecialchars($label) ?></span>
                            <i class="bi bi-chevron-down small opacity-75" aria-hidden="true"></i>
                        </a>
                        <div class="collapse show submenu border-bottom border-white border-opacity-10" id="<?= htmlspecialchars($bucketId, ENT_QUOTES, 'UTF-8') ?>">
                            <?php
                            if ($projects === []) { ?>
                                <span class="d-block px-3 py-2 small text-white-50">No projects</span>
                            <?php } else {
                                foreach ($projects as $project) { ?>
                                    <a href="https://<?= urlencode($project) ?>/" target="_blank" rel="noopener"> 📁 <?= htmlspecialchars($project) ?> </a>
                                <?php }
                            } ?>
                        </div>
                        <?php
                    };
                    if ($htmlProjects !== []) {
                        $renderSidebarBucket('sidebar-bucket-html', 'HTML', $htmlProjects);
                    }
                    $renderSidebarBucket('sidebar-bucket-mywork', 'My Work', $myWorkRegularProjects);
                    $renderSidebarBucket('sidebar-bucket-work', 'Work', $workRegularProjects);
                }
                ?>
            </div>
        </nav>
        
        <div class="content">
            <h1 class="mb-4 text-center">Docker Dashboard</h1>
            <?php if ($unlockFlash !== '') { ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <?= htmlspecialchars($unlockFlash, ENT_QUOTES, 'UTF-8') ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php } ?>
            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                <div class="d-flex flex-wrap gap-2">
                    <a href="https://tracker.pmtechlab.pk/login" class="btn btn-warning" target="_blank" rel="noopener">
                        <i class="bi bi-gear-fill" aria-hidden="true"></i> Manage project
                    </a>
                    <button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#readmeModal">
                        <i class="bi bi-book" aria-hidden="true"></i> Read ME
                    </button>
                </div>
                <input type="text" id="searchInput" class="form-control search-box" style="max-width: 16rem;" placeholder="Search…" onkeyup="filterItems()">
            </div>
            
            <div class="card mb-3">
                <div class="card-header" data-bs-toggle="collapse" href="#dashboard-applications" role="button">Applications</div>
                <div class="collapse show" id="dashboard-applications">
                    <div class="card-body">
                        <?php foreach ($applications as $app): ?>
                            <a href="<?= htmlspecialchars($app['url']) ?>" class="btn btn-success mb-2" target="_blank" rel="noopener">
                                <i class="bi <?= htmlspecialchars($app['icon']) ?>" aria-hidden="true"></i>
                                <?= htmlspecialchars($app['name']) ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            
            <div class="card mb-3">
                <div class="card-header" data-bs-toggle="collapse" href="#dashboard-projects" role="button">Projects</div>
                <div class="collapse show" id="dashboard-projects">
                    <div class="card-body">
                        <?php
                        if (!$myworkVisible) {
                            $anyDashboard = false;
                            $renderDashboardBucket = static function (string $bucketId, string $label, array $projects): void {
                                ?>
                                <div class="border rounded mb-3 overflow-hidden">
                                    <button class="w-100 btn btn-light text-start d-flex justify-content-between align-items-center rounded-0 py-2 px-3 fw-semibold small" type="button" data-bs-toggle="collapse" data-bs-target="#<?= htmlspecialchars($bucketId, ENT_QUOTES, 'UTF-8') ?>" aria-expanded="true">
                                        <span><?= htmlspecialchars($label) ?></span>
                                        <i class="bi bi-chevron-down small text-muted" aria-hidden="true"></i>
                                    </button>
                                    <div class="collapse show border-top" id="<?= htmlspecialchars($bucketId, ENT_QUOTES, 'UTF-8') ?>">
                                        <div class="p-3 bg-body-secondary bg-opacity-25">
                                            <?php
                                            if ($projects === []) { ?>
                                                <span class="text-muted small">No folders in this bucket.</span>
                                            <?php } else {
                                                foreach ($projects as $project) { ?>
                                                    <a href="https://<?= urlencode($project) ?>/" class="btn btn-primary mb-2 me-1" target="_blank" rel="noopener">📁 <?= htmlspecialchars($project) ?></a>
                                                <?php }
                                            } ?>
                                        </div>
                                    </div>
                                </div>
                                <?php
                            };
                            if ($workHtmlProjects !== []) {
                                $anyDashboard = true;
                                $renderDashboardBucket('dashboard-bucket-html', 'HTML', $workHtmlProjects);
                            }
                            if ($workRegularProjects !== []) {
                                $anyDashboard = true;
                                $renderDashboardBucket('dashboard-bucket-work', 'Work', $workRegularProjects);
                            }
                            if (!$anyDashboard) { ?>
                                <p class="text-muted mb-0">
                                    <?php if ($myworkHasProjects) { ?>
                                        My Work projects are hidden. Use the <strong>key</strong> button (bottom-right) and enter your secret.
                                    <?php } else { ?>
                                        No project folders found under <code>Work</code>.
                                    <?php } ?>
                                </p>
                            <?php }
                        } else {
                            $renderDashboardBucket = static function (string $bucketId, string $label, array $projects): void {
                                ?>
                                <div class="border rounded mb-3 overflow-hidden">
                                    <button class="w-100 btn btn-light text-start d-flex justify-content-between align-items-center rounded-0 py-2 px-3 fw-semibold small" type="button" data-bs-toggle="collapse" data-bs-target="#<?= htmlspecialchars($bucketId, ENT_QUOTES, 'UTF-8') ?>" aria-expanded="true">
                                        <span><?= htmlspecialchars($label) ?></span>
                                        <i class="bi bi-chevron-down small text-muted" aria-hidden="true"></i>
                                    </button>
                                    <div class="collapse show border-top" id="<?= htmlspecialchars($bucketId, ENT_QUOTES, 'UTF-8') ?>">
                                        <div class="p-3 bg-body-secondary bg-opacity-25">
                                            <?php
                                            if ($projects === []) { ?>
                                                <span class="text-muted small">No folders in this bucket.</span>
                                            <?php } else {
                                                foreach ($projects as $project) { ?>
                                                    <a href="https://<?= urlencode($project) ?>/" class="btn btn-primary mb-2 me-1" target="_blank" rel="noopener">📁 <?= htmlspecialchars($project) ?></a>
                                                <?php }
                                            } ?>
                                        </div>
                                    </div>
                                </div>
                                <?php
                            };
                            if ($htmlProjects !== []) {
                                $renderDashboardBucket('dashboard-bucket-html', 'HTML', $htmlProjects);
                            }
                            $renderDashboardBucket('dashboard-bucket-mywork', 'My Work', $myWorkRegularProjects);
                            $renderDashboardBucket('dashboard-bucket-work', 'Work', $workRegularProjects);
                        }
                        ?>
                    </div>
                </div>
            </div>
            <div class="card mb-3">
                <div class="card-header d-flex justify-content-between align-items-center" data-bs-toggle="collapse" href="#dashboard-serverinfo" role="button">
                    <span>Server Info</span>
                    <span class="d-flex align-items-center gap-2">
                        <?php if ($stackFromCache) { ?>
                            <span class="badge text-bg-light text-muted border">cached</span>
                        <?php } ?>
                        <a class="small text-decoration-none" title="phpinfo()" href="phpinfo.php" target="_blank" rel="noopener" onclick="event.stopPropagation()">phpinfo()</a>
                    </span>
                </div>
                <div class="collapse show" id="dashboard-serverinfo">
                    <div class="card-body">
                        <p class="text-muted small mb-3">Click a card for detailed information.</p>
                        <?php
                        $renderStackCards = static function (array $items) use ($stackStatusClass): void {
                            foreach ($items as $item) {
                                $itemId = (string) ($item['id'] ?? '');
                                $itemStatus = (string) ($item['status'] ?? 'unknown');
                                ?>
                                <div class="col-12 col-md-6 col-xl-4">
                                    <button
                                        type="button"
                                        class="stack-summary-card btn w-100 h-100 p-3"
                                        data-bs-toggle="modal"
                                        data-bs-target="#stackInfoModal"
                                        data-stack-id="<?= htmlspecialchars($itemId, ENT_QUOTES, 'UTF-8') ?>"
                                    >
                                        <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                            <span class="fw-semibold">
                                                <i class="bi <?= htmlspecialchars((string) ($item['icon'] ?? 'bi-info-circle'), ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
                                                <?= htmlspecialchars((string) ($item['name'] ?? $itemId), ENT_QUOTES, 'UTF-8') ?>
                                            </span>
                                            <span class="badge <?= htmlspecialchars($stackStatusClass($itemStatus), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($itemStatus, ENT_QUOTES, 'UTF-8') ?></span>
                                        </div>
                                        <div class="stack-summary-text"><?= htmlspecialchars((string) ($item['summary'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                                        <?php if (!empty($item['serving'])) { ?>
                                            <div class="mt-2"><span class="badge text-bg-primary">active</span></div>
                                        <?php } ?>
                                    </button>
                                </div>
                                <?php
                            }
                        };

                        $groupTitles = [
                            'request' => 'Current request',
                            'php' => 'PHP runtimes',
                            'service' => 'Infrastructure',
                            'note' => 'Notes',
                        ];
                        foreach ($groupTitles as $groupKey => $groupTitle) {
                            $items = $stackByGroup[$groupKey] ?? [];
                            if ($items === []) {
                                continue;
                            }
                            ?>
                            <h6 class="text-muted text-uppercase small fw-semibold mb-2<?= $groupKey === 'request' ? '' : ' mt-3' ?>"><?= htmlspecialchars($groupTitle, ENT_QUOTES, 'UTF-8') ?></h6>
                            <div class="row g-2 mb-1">
                                <?php $renderStackCards($items); ?>
                            </div>
                        <?php } ?>
                        <?php if ($missingStackItems !== []) { ?>
                            <div class="mt-3 pt-3 border-top">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="showMissingContainers">
                                    <label class="form-check-label text-muted text-uppercase small fw-semibold" for="showMissingContainers">
                                        Show missing (<?= count($missingStackItems) ?>)
                                    </label>
                                </div>
                                <div id="missingContainersRow" class="row g-2 mt-2 d-none">
                                    <?php $renderStackCards($missingStackItems); ?>
                                </div>
                            </div>
                        <?php } ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="mywork-gate-fab-wrap">
        <?php if (!$myworkVisible) { ?>
            <button type="button" class="btn btn-primary mywork-gate-fab" data-bs-toggle="modal" data-bs-target="#myworkUnlockModal" title="Unlock My Work" aria-label="Unlock My Work">
                <i class="bi bi-key-fill" aria-hidden="true"></i>
            </button>
        <?php } else { ?>
            <form method="post" class="m-0">
                <input type="hidden" name="lock_mywork" value="1">
                <button type="submit" class="btn btn-secondary mywork-gate-fab" title="Hide My Work projects" aria-label="Hide My Work projects">
                    <i class="bi bi-door-closed-fill" aria-hidden="true"></i>
                </button>
            </form>
        <?php } ?>
    </div>

    <?php if ($unlockFlash !== '') { ?>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var el = document.getElementById('myworkUnlockModal');
            if (el && typeof bootstrap !== 'undefined') {
                bootstrap.Modal.getOrCreateInstance(el).show();
            }
        });
    </script>
    <?php } ?>

    <div class="modal fade readme-lightbox" id="readmeModal" tabindex="-1" aria-labelledby="readmeModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-scrollable modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title fs-5" id="readmeModalLabel">README</h2>
                    <div class="d-flex align-items-center gap-2">
                        <a href="readme.php" class="btn btn-sm btn-outline-primary" target="_blank" rel="noopener">Open preview</a>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                </div>
                <div class="modal-body">
                    <iframe id="readmePreviewFrame" title="README preview" loading="lazy" src="about:blank" data-src="readme.php?embed=1"></iframe>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="stackInfoModal" tabindex="-1" aria-labelledby="stackInfoModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-scrollable modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title fs-5" id="stackInfoModalLabel">Stack details</h2>
                    <div class="d-flex align-items-center gap-2">
                        <a id="stackInfoModalLink" class="btn btn-sm btn-outline-primary d-none" href="#" target="_blank" rel="noopener">Open</a>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                </div>
                <div class="modal-body">
                    <p id="stackInfoModalSummary" class="text-muted small"></p>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered align-middle mb-0">
                            <tbody id="stackInfoModalBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script type="application/json" id="stackInfoData"><?=
        htmlspecialchars(
            json_encode(
                array_column($stackItems, null, 'id'),
                JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
            ) ?: '{}',
            ENT_NOQUOTES,
            'UTF-8'
        )
    ?></script>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var readmeModal = document.getElementById('readmeModal');
            var readmeFrame = document.getElementById('readmePreviewFrame');
            if (readmeModal && readmeFrame) {
                readmeModal.addEventListener('show.bs.modal', function () {
                    if (readmeFrame.getAttribute('src') === 'about:blank') {
                        readmeFrame.setAttribute('src', readmeFrame.getAttribute('data-src') || 'readme.php?embed=1');
                    }
                });
            }

            var stackDataEl = document.getElementById('stackInfoData');
            var stackModal = document.getElementById('stackInfoModal');
            var stackTitle = document.getElementById('stackInfoModalLabel');
            var stackSummary = document.getElementById('stackInfoModalSummary');
            var stackBody = document.getElementById('stackInfoModalBody');
            var stackLink = document.getElementById('stackInfoModalLink');
            var stackMap = {};
            if (stackDataEl) {
                try {
                    stackMap = JSON.parse(stackDataEl.textContent || '{}') || {};
                } catch (e) {
                    stackMap = {};
                }
            }

            if (stackModal && stackBody) {
                stackModal.addEventListener('show.bs.modal', function (event) {
                    var trigger = event.relatedTarget;
                    var id = trigger && trigger.getAttribute ? trigger.getAttribute('data-stack-id') : '';
                    var item = (id && stackMap[id]) ? stackMap[id] : null;
                    if (!item) {
                        stackTitle.textContent = 'Stack details';
                        stackSummary.textContent = 'No details available.';
                        stackBody.innerHTML = '';
                        stackLink.classList.add('d-none');
                        return;
                    }

                    stackTitle.textContent = item.name || id;
                    stackSummary.textContent = item.summary || '';
                    stackBody.innerHTML = '';
                    var details = item.details || {};
                    Object.keys(details).forEach(function (label) {
                        var tr = document.createElement('tr');
                        var th = document.createElement('th');
                        th.scope = 'row';
                        th.className = 'bg-body-secondary bg-opacity-25';
                        th.style.width = '14rem';
                        th.textContent = label;
                        var td = document.createElement('td');
                        var code = document.createElement('code');
                        code.className = 'text-break user-select-all';
                        code.textContent = String(details[label]);
                        td.appendChild(code);
                        tr.appendChild(th);
                        tr.appendChild(td);
                        stackBody.appendChild(tr);
                    });

                    if (item.url) {
                        stackLink.href = item.url;
                        stackLink.textContent = item.url.indexOf('phpinfo') !== -1 ? 'phpinfo()' : 'Open';
                        stackLink.classList.remove('d-none');
                    } else {
                        stackLink.classList.add('d-none');
                    }
                });
            }

            var showMissingEl = document.getElementById('showMissingContainers');
            var missingRowEl = document.getElementById('missingContainersRow');
            if (showMissingEl && missingRowEl) {
                var syncMissingVisibility = function () {
                    missingRowEl.classList.toggle('d-none', !showMissingEl.checked);
                };
                showMissingEl.addEventListener('change', syncMissingVisibility);
                syncMissingVisibility();
            }
        });
    </script>

    <div class="modal fade" id="myworkUnlockModal" tabindex="-1" aria-labelledby="myworkUnlockModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="post" action="">
                    <div class="modal-header">
                        <h2 class="modal-title fs-5" id="myworkUnlockModalLabel">Unlock My Work</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p class="text-muted small mb-2">Enter the secret to list My Work projects.</p>
                        <label for="mywork_secret" class="form-label">Secret</label>
                        <input type="password" class="form-control" id="mywork_secret" name="mywork_secret" autocomplete="off" required>
                        <input type="hidden" name="unlock_mywork" value="1">
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Unlock</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</body>
</html>

