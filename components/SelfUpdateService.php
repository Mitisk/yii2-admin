<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\components;

use Mitisk\Yii2Admin\Module;
use Mitisk\Yii2Admin\models\Settings;
use Yii;
use yii\base\Component;
use yii\helpers\FileHelper;

/**
 * Сервис самообновления модуля через composer.
 *
 * Состояние обновления хранится в настройках (`HIDDEN.admin_update_state`),
 * поэтому оно одинаково видно из web- и console-приложения, даже если у них
 * разные `@runtime`. Лог пишется в файл, путь к которому лежит в состоянии.
 *
 * Сценарии запуска:
 *  - из админки: {@see startBackground()} запускает `php yii admin/update`
 *    отсоединённым процессом;
 *  - вручную: `php yii admin/update` в терминале или по cron.
 *
 * @category Component
 * @package  Mitisk\Yii2Admin\components
 * @author   Mitisk <akimkinpit@gmail.com>
 * @license  https://opensource.org/licenses/MIT MIT License
 * @link     https://github.com/mitisk/yii2-admin
 */
class SelfUpdateService extends Component
{
    public const PACKAGE = 'mitisk/yii2-admin';
    public const CONTENT_PACKAGE = 'mitisk/yii2-admin-content';
    public const WAF_PACKAGE = 'mitisk/yii2-lightweight-waf';
    public const S3_PACKAGE = 'aws/aws-sdk-php';
    public const XLSX_PACKAGE = 'openspout/openspout';

    public const PATH_SETTINGS = ['php_path', 'composer_path'];

    public const MODE_UPDATE = 'update';
    public const MODE_PREVIEW = 'preview';
    public const MODE_RETRY_FINISH = 'retry-finish';
    public const MODE_INSTALL_CONTENT = 'install-content';
    public const MODE_INSTALL_WAF = 'install-waf';
    public const MODE_INSTALL_S3 = 'install-s3';
    public const MODE_INSTALL_XLSX = 'install-xlsx';
    public const MODE_UPDATE_ALL = 'update-all';
    public const MODE_UPDATE_PACKAGE = 'update-package:';

    private const INSTALL_PACKAGES = [
        self::MODE_INSTALL_CONTENT => [self::CONTENT_PACKAGE, '^1.0'],
        self::MODE_INSTALL_WAF => [self::WAF_PACKAGE, '^2.3'],
        self::MODE_INSTALL_S3 => [self::S3_PACKAGE, '^3.0'],
        self::MODE_INSTALL_XLSX => [self::XLSX_PACKAGE, '^4.24.5 || ^5.0'],
    ];

    public const STATUS_IDLE = 'idle';
    public const STATUS_STARTING = 'starting';
    public const STATUS_RUNNING = 'running';
    public const STATUS_FINISHED = 'finished';
    public const STATUS_FAILED = 'failed';

    /** Через сколько секунд незавершённое обновление считается зависшим. */
    public const STALE_AFTER = 1800;
    private const START_TIMEOUT = 30;

    private const STATE_SECTION = 'HIDDEN';
    private const STATE_KEY = 'admin_update_state';

    // ------------------------------------------------------------------
    // Пути и бинарники
    // ------------------------------------------------------------------

    /**
     * Корень composer-проекта (каталог, где лежат composer.json и vendor/).
     */
    public function getProjectRoot(): string
    {
        return dirname(Yii::getAlias('@vendor'));
    }

    /**
     * Путь к консольному скрипту `yii`.
     */
    public function getYiiScript(): ?string
    {
        $candidates = [
            Yii::getAlias('@app') . '/yii',
            $this->getProjectRoot() . '/yii',
        ];
        foreach ($candidates as $path) {
            if (is_file($path)) {
                return $path;
            }
        }
        return null;
    }

    /**
     * Путь к PHP CLI. Под PHP-FPM константа PHP_BINARY указывает на php-fpm,
     * поэтому ищем отдельно.
     */
    public function findPhp(): ?string
    {
        $fromSettings = (string)Yii::$app->settings->get('GENERAL', 'php_path', '');
        if ($this->isPhpCliExecutable($fromSettings)) {
            return $fromSettings;
        }

        $candidates = [];
        if (PHP_BINARY && in_array(PHP_SAPI, ['cli', 'cli-server'], true)) {
            $candidates[] = PHP_BINARY;
        }
        $names = PHP_OS_FAMILY === 'Windows' ? ['php.exe'] : ['php', 'php' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION];
        $dirs = array_merge(
            PHP_BINARY ? [dirname(PHP_BINARY)] : [],
            [PHP_BINDIR],
            $this->getPathDirs(),
            ['/usr/local/bin', '/usr/bin'],
        );
        foreach (array_unique($dirs) as $dir) {
            foreach ($names as $name) {
                $candidates[] = $dir . '/' . $name;
            }
        }

        foreach (array_unique($candidates) as $path) {
            if ($this->isPhpCliExecutable($path)) {
                return $path;
            }
        }
        return null;
    }

    private function isPhpCliExecutable(string $path): bool
    {
        return is_file($path) && is_executable($path)
            && !preg_match('/^php(?:[\d.]+)?[-_]?(?:cgi|fpm|dbg)/i', basename($path));
    }

    /**
     * Команда запуска composer (бинарник или `php composer.phar`).
     *
     * @return string[]|null Массив частей команды или null, если не найден.
     */
    public function findComposer(): ?array
    {
        $fromSettings = (string)Yii::$app->settings->get('GENERAL', 'composer_path', '');
        if ($fromSettings !== '') {
            return $this->composerCommandFor($fromSettings);
        }

        $root = $this->getProjectRoot();
        $candidates = [
            $root . '/composer.phar',
            $root . '/composer',
        ];
        $composerHome = getenv('COMPOSER_HOME');
        if ($composerHome) {
            $candidates[] = $composerHome . '/composer.phar';
        }
        foreach ($this->getPathDirs() as $dir) {
            $candidates[] = $dir . '/composer';
            $candidates[] = $dir . '/composer.phar';
        }
        $candidates[] = '/usr/local/bin/composer';
        $candidates[] = '/usr/bin/composer';
        $home = getenv('HOME') ?: '';
        if ($home !== '') {
            $candidates[] = $home . '/composer.phar';
            $candidates[] = $home . '/bin/composer';
            $candidates[] = $home . '/.local/bin/composer';
        }

        foreach (array_unique($candidates) as $path) {
            if (is_file($path)) {
                $cmd = $this->composerCommandFor($path);
                if ($cmd !== null) {
                    return $cmd;
                }
            }
        }
        return null;
    }

    private function composerCommandFor(string $path): ?array
    {
        if (!is_file($path)) {
            return null;
        }
        if (str_ends_with($path, '.phar') || !is_executable($path)) {
            $php = $this->findPhp();
            return $php ? [$php, $path] : null;
        }
        return [$path];
    }

    /**
     * @return string[]
     */
    private function getPathDirs(): array
    {
        $path = (string)(getenv('PATH') ?: '');
        $dirs = array_filter(explode(PATH_SEPARATOR, $path));
        return array_values(array_unique($dirs));
    }

    private function getPowerShell(): ?string
    {
        $path = (getenv('SystemRoot') ?: 'C:/Windows') . '/System32/WindowsPowerShell/v1.0/powershell.exe';
        return is_file($path) ? $path : null;
    }

    /**
     * Окружение для composer: без HOME composer отказывается работать,
     * а под FPM HOME обычно не задан.
     *
     * @return array<string, string>
     */
    public function getComposerEnv(): array
    {
        $home = Yii::getAlias('@runtime') . '/composer';
        FileHelper::createDirectory($home);

        return [
            'COMPOSER_HOME' => $home,
            'COMPOSER_ALLOW_SUPERUSER' => '1',
            'COMPOSER_NO_INTERACTION' => '1',
            'COMPOSER_MEMORY_LIMIT' => '-1',
        ];
    }

    // ------------------------------------------------------------------
    // Информация о пакете
    // ------------------------------------------------------------------

    /**
     * Ограничение версии пакета из composer.json проекта.
     */
    public function getConstraint(): ?string
    {
        $json = $this->getProjectManifest();
        $constraint = $json['require'][self::PACKAGE] ?? $json['require-dev'][self::PACKAGE] ?? null;
        return is_string($constraint) ? $constraint : null;
    }

    private function getProjectManifest(): array
    {
        $file = $this->getProjectRoot() . '/composer.json';
        if (!is_file($file)) {
            return [];
        }
        $json = json_decode((string)file_get_contents($file), true);
        return is_array($json) ? $json : [];
    }

    /** @return array<mixed> Метаданные установленных пакетов Composer 1 или 2. */
    private function getInstalledMetadata(): array
    {
        $file = Yii::getAlias('@vendor') . '/composer/installed.json';
        if (!is_file($file)) {
            return [];
        }
        $metadata = json_decode((string)file_get_contents($file), true);
        return is_array($metadata) ? $metadata : [];
    }

    /** @return string[] Пакеты, которые Composer обновляет вместе с админкой. */
    public function getUpdatePackages(): array
    {
        $installed = $this->getInstalledVersions();
        $packages = [self::PACKAGE];
        foreach ([self::WAF_PACKAGE, self::CONTENT_PACKAGE] as $package) {
            if (array_key_exists($package, $installed)) {
                $packages[] = $package;
            }
        }
        return $packages;
    }

    /**
     * @param array<string, string|null> $installed
     * @return array<string, bool> Доступность фоновой установки по режимам.
     */
    public function getInstallAvailability(array $installed): array
    {
        $availability = [];
        foreach (self::INSTALL_PACKAGES as $mode => [$package]) {
            $availability[$mode] = !array_key_exists($package, $installed) && $this->canRunInBackground($mode);
        }
        return $availability;
    }

    /** @return array<string, string|null> Версии установленных пакетов из метаданных Composer. */
    public function getInstalledVersions(): array
    {
        $metadata = $this->getInstalledMetadata();
        $installed = $metadata['packages'] ?? $metadata;
        $versions = [];
        foreach (is_array($installed) ? $installed : [] as $package) {
            if (is_array($package) && is_string($package['name'] ?? null)) {
                $versions[$package['name']] = is_string($package['version'] ?? null) ? $package['version'] : null;
            }
        }

        return $versions;
    }

    /** @return array<string, string> Типы прямых зависимостей проекта. */
    public function getDependencyTypes(): array
    {
        $manifest = $this->getProjectManifest();
        return array_fill_keys(array_keys((array)($manifest['require'] ?? [])), 'Прямая')
            + array_fill_keys(array_keys((array)($manifest['require-dev'] ?? [])), 'Для разработки');
    }

    public static function getOperationLabel(string $mode): string
    {
        if (str_starts_with($mode, self::MODE_UPDATE_PACKAGE)) {
            return 'Обновление ' . substr($mode, strlen(self::MODE_UPDATE_PACKAGE));
        }
        return match ($mode) {
            self::MODE_UPDATE => 'Обновление пакетов',
            self::MODE_PREVIEW => 'Проверка обновления',
            self::MODE_RETRY_FINISH => 'Повтор завершения',
            self::MODE_INSTALL_CONTENT => 'Установка пакета контента',
            self::MODE_INSTALL_WAF => 'Установка WAF',
            self::MODE_INSTALL_S3 => 'Установка AWS SDK для S3',
            self::MODE_INSTALL_XLSX => 'Установка OpenSpout для XLSX',
            self::MODE_UPDATE_ALL => 'Обновление всех зависимостей',
            default => 'Журнал операции',
        };
    }

    /**
     * Был ли vendor установлен без dev-зависимостей (composer 2 пишет это в installed.json).
     */
    public function isInstalledWithoutDev(): bool
    {
        return ($this->getInstalledMetadata()['dev'] ?? null) === false;
    }

    /**
     * Грубая проверка: попадает ли свежий релиз в ограничение composer.json.
     * Сравнивает только мажорную версию для `^` и `~`.
     */
    public function constraintAllows(?string $constraint, ?string $latest): ?bool
    {
        if ($constraint === null || $latest === null) {
            return null;
        }
        $constraint = trim($constraint);
        if ($constraint === '*' || str_starts_with($constraint, 'dev-') || str_contains($constraint, '@dev')) {
            return true;
        }
        if (!preg_match('/^[\^~]?\s*v?(\d+)/', $constraint, $m)) {
            return null;
        }
        $major = (int)$m[1];
        $latestMajor = (int)explode('.', ltrim($latest, 'vV'))[0];
        if ($major === 0 && str_starts_with($constraint, '^')) {
            // ^0.x — composer трактует как ~0.x
            return $latestMajor === 0;
        }
        return $latestMajor === $major;
    }

    // ------------------------------------------------------------------
    // Проверки окружения
    // ------------------------------------------------------------------

    /**
     * Список проверок для запуска обновления из админки.
     *
     * @return array<int, array{key: string, ok: bool, label: string, hint: string}>
     */
    public function checkBackground(): array
    {
        $root = $this->getProjectRoot();
        $checks = [];

        $checks[] = [
            'key' => 'os',
            'ok' => PHP_OS_FAMILY !== 'Windows' || $this->getPowerShell() !== null,
            'label' => 'Операционная система поддерживает фоновый запуск',
            'hint' => 'PowerShell не найден. Запустите обновление вручную: php yii admin/update.',
        ];
        $checks[] = [
            'key' => 'proc_open',
            'ok' => function_exists('proc_open'),
            'label' => 'Функция proc_open доступна',
            'hint' => 'proc_open отключена в disable_functions. Запустите вручную или по cron.',
        ];
        $php = $this->findPhp();
        $checks[] = [
            'key' => 'php',
            'ok' => $php !== null,
            'label' => 'PHP CLI найден' . ($php ? ': ' . $php : ''),
            'hint' => 'Укажите «Путь к PHP CLI» в разделе «Настройки → Основные».',
        ];
        $composer = $this->findComposer();
        $checks[] = [
            'key' => 'composer',
            'ok' => $composer !== null,
            'label' => 'Composer найден' . ($composer ? ': ' . implode(' ', $composer) : ''),
            'hint' => 'Укажите путь к composer или composer.phar в разделе «Настройки → Основные».',
        ];
        $yii = $this->getYiiScript();
        $checks[] = [
            'key' => 'yii',
            'ok' => $yii !== null,
            'label' => 'Консольный скрипт yii найден' . ($yii ? ': ' . $yii : ''),
            'hint' => 'Скрипт yii не найден в ' . Yii::getAlias('@app') . ' и ' . $root,
        ];
        $checks[] = [
            'key' => 'composer_json',
            'ok' => is_file($root . '/composer.json'),
            'label' => 'composer.json найден в ' . $root,
            'hint' => 'Проект должен быть установлен через composer.',
        ];

        $writable = [
            $root . '/vendor',
            $root . '/vendor/composer',
            $root . '/vendor/mitisk/yii2-admin',
        ];
        if (is_file($root . '/composer.lock')) {
            $writable[] = $root . '/composer.lock';
        } else {
            $writable[] = $root;
        }
        $notWritable = array_values(array_filter($writable, static fn($p) => !is_writable($p)));
        $checks[] = [
            'key' => 'writable',
            'ok' => $notWritable === [],
            'label' => 'Права на запись в vendor и composer.lock',
            'hint' => 'Нет прав на запись: ' . implode(', ', $notWritable)
                . '. Выдайте права пользователю веб-сервера или запускайте обновление по cron от владельца файлов.',
        ];
        $checks[] = [
            'key' => 'runtime',
            'ok' => is_writable(Yii::getAlias('@runtime')),
            'label' => 'Каталог runtime доступен для записи лога',
            'hint' => 'Нет прав на запись в ' . Yii::getAlias('@runtime'),
        ];

        return $checks;
    }

    private function checksForMode(string $mode): array
    {
        $checks = $this->checkBackground();
        if (isset(self::INSTALL_PACKAGES[$mode])) {
            $checks[] = [
                'key' => 'composer_json_writable',
                'ok' => is_writable($this->getProjectRoot() . '/composer.json'),
                'label' => 'Файл composer.json доступен для записи',
                'hint' => 'Для установки пакета нужен доступ на запись в composer.json.',
            ];
        }
        $skip = match ($mode) {
            self::MODE_PREVIEW => ['writable'],
            self::MODE_RETRY_FINISH => ['writable', 'composer', 'composer_json'],
            default => [],
        };
        return array_filter($checks, static fn ($check) => !in_array($check['key'], $skip, true));
    }

    public function canRunInBackground(string $mode = self::MODE_UPDATE): bool
    {
        foreach ($this->checksForMode($mode) as $check) {
            if (!$check['ok']) {
                return false;
            }
        }
        return true;
    }

    // ------------------------------------------------------------------
    // Состояние
    // ------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    public function getState(): array
    {
        $state = Yii::$app->settings->get(self::STATE_SECTION, self::STATE_KEY, []);
        if (!is_array($state)) {
            $state = [];
        }
        $state += [
            'status' => self::STATUS_IDLE,
            'started_at' => null,
            'finished_at' => null,
            'pid' => null,
            'log' => null,
            'message' => null,
            'exit_code' => null,
            'version_from' => null,
            'version_to' => null,
            'mode' => self::MODE_UPDATE,
            'finish_pending' => false,
        ];

        // Зависшее обновление: процесс умер или прошло слишком много времени
        if (in_array($state['status'], [self::STATUS_STARTING, self::STATUS_RUNNING], true)) {
            $age = time() - (int)($state['started_at'] ?? 0);
            $dead = $state['pid'] && !$this->isProcessAlive((int)$state['pid']);
            $neverStarted = $state['status'] === self::STATUS_STARTING && $age > self::START_TIMEOUT;
            if ($neverStarted || $age > self::STALE_AFTER || ($dead && $age > 15)) {
                $state['status'] = self::STATUS_FAILED;
                $state['message'] = 'Процесс обновления завершился без результата (зависание или падение).';
                $state['finished_at'] = time();
                $this->saveState($state);
            }
        }

        return $state;
    }

    /**
     * @param array<string, mixed> $state
     */
    public function saveState(array $state): void
    {
        Yii::$app->settings->set(
            self::STATE_SECTION,
            self::STATE_KEY,
            json_encode($state, JSON_UNESCAPED_UNICODE),
            'json'
        );
    }

    /**
     * @param array<string, mixed> $patch
     */
    public function updateState(array $patch): array
    {
        $state = array_merge($this->getState(), $patch);
        $this->saveState($state);
        return $state;
    }

    public function isRunning(): bool
    {
        return in_array($this->getState()['status'], [self::STATUS_STARTING, self::STATUS_RUNNING], true);
    }

    private function isProcessAlive(int $pid): bool
    {
        if ($pid <= 0) {
            return false;
        }
        if (function_exists('posix_kill')) {
            return @posix_kill($pid, 0);
        }
        if (is_dir('/proc')) {
            return file_exists('/proc/' . $pid);
        }
        return true; // не умеем проверять — считаем живым
    }

    /**
     * Хвост лога обновления.
     */
    public function readLog(int $maxBytes = 200000): string
    {
        $log = $this->getState()['log'] ?? null;
        if (!$log || !is_file($log)) {
            return '';
        }
        $size = (int)filesize($log);
        $handle = fopen($log, 'rb');
        if (!$handle) {
            return '';
        }
        if ($size > $maxBytes) {
            fseek($handle, $size - $maxBytes);
        }
        $data = (string)stream_get_contents($handle);
        fclose($handle);
        if (is_file($log . '.err')) {
            $data .= (string)file_get_contents($log . '.err', false, null, max(0, filesize($log . '.err') - $maxBytes), $maxBytes);
        }
        return substr($data, -$maxBytes);
    }

    // ------------------------------------------------------------------
    // Запуск
    // ------------------------------------------------------------------

    /**
     * Запускает `php yii admin/update` отсоединённым фоновым процессом.
     *
     * @throws \RuntimeException если запуск невозможен.
     */
    public function startBackground(string $mode = self::MODE_UPDATE): array
    {
        $this->validateMode($mode);
        $this->getSelectedPackage($mode);
        $logDir = Yii::getAlias('@runtime') . '/admin-update';
        FileHelper::createDirectory($logDir);
        $lock = fopen($logDir . '/start.lock', 'c');
        if ($lock === false) {
            throw new \RuntimeException('Не удалось открыть файл блокировки запуска.');
        }
        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                throw new \RuntimeException('Другая операция уже запускается.');
            }
            return $this->launchBackground($mode, $logDir);
        } finally {
            fclose($lock);
        }
    }

    private function launchBackground(string $mode, string $logDir): array
    {
        if ($this->isRunning()) {
            throw new \RuntimeException('Обновление уже выполняется.');
        }
        $state = $this->getState();
        if ($mode === self::MODE_RETRY_FINISH && !$state['finish_pending']) {
            throw new \RuntimeException('Нет незавершённых миграций после обновления.');
        }
        foreach ($this->checksForMode($mode) as $check) {
            if (!$check['ok']) {
                throw new \RuntimeException($check['hint']);
            }
        }

        $php = $this->findPhp();
        $yii = $this->getYiiScript();
        if ($php === null || $yii === null) {
            throw new \RuntimeException('Не удалось найти PHP CLI или консольный скрипт yii.');
        }
        $log = $logDir . '/' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.log';
        file_put_contents($log, '[' . date('Y-m-d H:i:s') . "] Запуск операции из админки...\n");

        $state = [
            'status' => self::STATUS_STARTING,
            'started_at' => time(),
            'finished_at' => null,
            'pid' => null,
            'log' => $log,
            'message' => null,
            'exit_code' => null,
            'version_from' => Module::VERSION,
            'version_to' => null,
            'mode' => $mode,
            'finish_pending' => $state['finish_pending'],
        ];
        $this->saveState($state);

        if (!$this->spawnBackground($php, $yii, $mode, $log)) {
            $this->updateState(['status' => self::STATUS_FAILED, 'message' => 'Не удалось запустить процесс.', 'finished_at' => time()]);
            throw new \RuntimeException('Не удалось запустить фоновый процесс.');
        }
        // PID и состояние записывает сам ребёнок. Родитель мог бы перезаписать уже готовый результат.
        return $state;
    }

    private function spawnBackground(string $php, string $yii, string $mode, string $log): bool
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $quote = static fn (string $value): string => "'" . str_replace("'", "''", $value) . "'";
            $arguments = '"' . $yii . '" admin/update --from-web=1 --mode=' . $mode;
            $script = '$ErrorActionPreference = "Stop"; $ProgressPreference = "SilentlyContinue";'
                . ' $worker = Start-Process -WindowStyle Hidden -PassThru'
                . ' -FilePath ' . $quote($php) . ' -ArgumentList ' . $quote($arguments)
                . ' -WorkingDirectory ' . $quote($this->getProjectRoot())
                . ' -RedirectStandardOutput ' . $quote($log)
                . ' -RedirectStandardError ' . $quote($log . '.err')
                . '; Write-Output ("yii2admin-pid:" + $worker.Id)';
            $command = [$this->getPowerShell(), '-NoLogo', '-NoProfile', '-NonInteractive', '-EncodedCommand',
                base64_encode(mb_convert_encoding($script, 'UTF-16LE', 'UTF-8'))];
        } else {
            $command = 'nohup ' . escapeshellarg($php) . ' ' . escapeshellarg($yii)
                . ' admin/update --from-web=1 --mode=' . escapeshellarg($mode)
                . ' >> ' . escapeshellarg($log) . ' 2>&1 & echo yii2admin-pid:$!';
        }

        $process = proc_open($command, [
            0 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'r'],
            1 => ['pipe', 'w'],
            2 => ['redirect', 1],
        ], $pipes, $this->getProjectRoot());
        if (!is_resource($process)) {
            return false;
        }
        $output = trim((string)stream_get_contents($pipes[1]));
        fclose($pipes[1]);
        if (proc_close($process) === 0 && preg_match('/^yii2admin-pid:[1-9][0-9]*\r?$/m', $output)) {
            return true;
        }
        file_put_contents($log, $output . PHP_EOL, FILE_APPEND);
        return false;
    }

    /**
     * Полный цикл обновления. Вызывается из консольной команды.
     *
     * @param callable(string): void $out Приёмник строк лога.
     *
     * @return int Код завершения (0 — успех).
     */
    public function run(callable $out, bool $fromWeb = false, string $mode = self::MODE_UPDATE): int
    {
        $this->validateMode($mode);
        $lockFile = Yii::getAlias('@runtime') . '/admin-update.lock';
        FileHelper::createDirectory(dirname($lockFile));
        $lock = fopen($lockFile, 'c');
        if (!$lock) {
            $out('Не удалось открыть файл блокировки обновления.');
            return 2;
        }
        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            $out('Обновление уже выполняется (lock: ' . $lockFile . ').');
            return 2;
        }

        $state = $this->getState();
        if ($state['status'] === self::STATUS_STARTING && (!$fromWeb || $state['mode'] !== $mode)) {
            fclose($lock);
            $out('Другая операция уже запускается.');
            return 2;
        }
        if ($fromWeb && $state['status'] !== self::STATUS_STARTING) {
            fclose($lock);
            $out('Запуск операции из админки больше не ожидается.');
            return 2;
        }
        if ($mode === self::MODE_RETRY_FINISH && !$state['finish_pending']) {
            fclose($lock);
            $out('Нет незавершённых миграций после обновления.');
            return 2;
        }
        if (!$fromWeb) {
            // Ручной запуск — заводим новое состояние
            $state = [
                'status' => self::STATUS_RUNNING,
                'started_at' => time(),
                'finished_at' => null,
                'pid' => getmypid() ?: null,
                'log' => null,
                'message' => null,
                'exit_code' => null,
                'version_from' => Module::VERSION,
                'version_to' => null,
                'mode' => $mode,
                'finish_pending' => $state['finish_pending'],
            ];
            $this->saveState($state);
        } else {
            $this->updateState(['status' => self::STATUS_RUNNING, 'pid' => getmypid() ?: null]);
        }

        $exit = 1;
        try {
            $exit = $this->doRun($out, $mode);
        } catch (\Throwable $e) {
            $out('ОШИБКА: ' . $e->getMessage());
            $exit = 1;
        } finally {
            $final = $this->getState();
            $successMessage = match ($mode) {
                self::MODE_PREVIEW => 'Проверка обновления завершена. План Composer показан в логе.',
                self::MODE_INSTALL_CONTENT => 'Пакет контента установлен.',
                self::MODE_INSTALL_WAF => 'Пакет WAF установлен. Подключение на сайте настраивается в web/index.php.',
                self::MODE_INSTALL_S3 => 'AWS SDK установлен. Подключение S3 настраивается в разделе «Хранилище файлов».',
                self::MODE_INSTALL_XLSX => 'OpenSpout установлен. Экспорт включается в настройках таблицы каждой сущности.',
                default => 'Обновление завершено.',
            };
            $this->saveState(array_merge($final, [
                'status' => $exit === 0 ? self::STATUS_FINISHED : self::STATUS_FAILED,
                'finished_at' => time(),
                'exit_code' => $exit,
                'message' => $exit === 0
                    ? $successMessage
                    : ($final['message'] ?: 'Обновление завершилось с ошибкой (код ' . $exit . ').'),
            ]));
            flock($lock, LOCK_UN);
            fclose($lock);
        }

        return $exit;
    }

    private function validateMode(string $mode): void
    {
        if (!isset(self::INSTALL_PACKAGES[$mode])
            && !in_array($mode, [self::MODE_UPDATE, self::MODE_PREVIEW, self::MODE_RETRY_FINISH, self::MODE_UPDATE_ALL], true)
            && !preg_match('~\Aupdate-package:[a-z0-9]+(?:[_.-][a-z0-9]+)*/[a-z0-9]+(?:[_.-][a-z0-9]+)*\z~', $mode)
        ) {
            throw new \InvalidArgumentException('Неизвестный режим обновления.');
        }
    }

    private function getSelectedPackage(string $mode): ?string
    {
        if (!str_starts_with($mode, self::MODE_UPDATE_PACKAGE)) {
            return null;
        }
        $package = substr($mode, strlen(self::MODE_UPDATE_PACKAGE));
        if (!array_key_exists($package, $this->getInstalledVersions())) {
            throw new \InvalidArgumentException('Пакет ' . $package . ' отсутствует среди установленных зависимостей.');
        }
        return $package;
    }

    private function doRun(callable $out, string $mode): int
    {
        $out('Корень проекта: ' . $this->getProjectRoot());
        $out('Текущая версия модуля: ' . Module::VERSION);
        if ($mode === self::MODE_RETRY_FINISH) {
            return $this->runFinish($out);
        }
        if ($mode !== self::MODE_PREVIEW && $this->getYiiScript() === null) {
            $out('Не найден консольный скрипт yii.');
            return 1;
        }

        $installPackage = self::INSTALL_PACKAGES[$mode][0] ?? null;
        if ($installPackage !== null && array_key_exists($installPackage, $this->getInstalledVersions())) {
            $out('Пакет ' . $installPackage . ' уже установлен.');
            return $this->getState()['finish_pending'] ? $this->runFinish($out) : 0;
        }

        $code = $this->runComposer($out, $mode, $this->getSelectedPackage($mode));
        if ($code !== 0 || $mode === self::MODE_PREVIEW) {
            return $code;
        }
        if ($installPackage !== null && !array_key_exists($installPackage, $this->getInstalledVersions())) {
            $message = 'Пакет ' . $installPackage . ' отсутствует в vendor после завершения Composer.';
            $this->updateState(['message' => $message]);
            $out($message);
            return 1;
        }
        $this->updateState(['finish_pending' => true]);
        return $this->runFinish($out);
    }

    /** @param callable(string): void $out */
    private function runComposer(callable $out, string $mode, ?string $selectedPackage): int
    {
        $root = $this->getProjectRoot();

        $composer = $this->findComposer();
        if ($composer === null) {
            $message = 'Composer не найден. Укажите путь в разделе «Настройки → Основные».';
            $this->updateState(['message' => $message]);
            $out($message);
            return 1;
        }
        $constraint = $this->getConstraint();
        $out('Ограничение в composer.json: ' . ($constraint ?? 'не найдено'));

        $install = self::INSTALL_PACKAGES[$mode] ?? null;
        $preview = $mode === self::MODE_PREVIEW;
        $command = $install === null ? 'update' : 'require';
        if ($install !== null) {
            [$package, $defaultConstraint] = $install;
            $manifest = $this->getProjectManifest();
            $constraint = $manifest['require'][$package] ?? $manifest['require-dev'][$package] ?? $defaultConstraint;
            $packages = [$package . ':' . $constraint];
        } elseif ($selectedPackage !== null) {
            $packages = [$selectedPackage];
        } elseif ($mode === self::MODE_UPDATE_ALL) {
            $packages = [];
        } else {
            $packages = $this->getUpdatePackages();
        }

        $args = array_merge($composer, [$command], $packages, [
            '--with-dependencies',
            '--no-interaction',
            '--no-progress',
            '--prefer-dist',
            '--optimize-autoloader',
        ]);
        if ($this->isInstalledWithoutDev()) {
            $args[] = $install === null ? '--no-dev' : '--update-no-dev';
        }
        if ($preview) {
            array_push($args, '--dry-run', '--no-scripts', '--no-ansi');
        }
        $out('');
        $out('> ' . implode(' ', $args));
        $targets = [];
        $logger = $preview ? static function (string $line) use ($out, $packages, &$targets): void {
            if (preg_match('/^\s*-\s+(Upgrading|Downgrading|Updating|Installing|Locking|Removing)\s+(\S+)\s+\(([^)]+)\)/', $line, $match)
                && in_array($match[2], $packages, true)
            ) {
                $versions = explode(' => ', $match[3], 2);
                $targets[$match[2]] = $match[1] === 'Removing' ? 'удаление' : end($versions);
            }
            $out($line);
        } : $out;
        $code = $this->exec($args, $root, $this->getComposerEnv(), $logger);
        if ($code !== 0) {
            $this->updateState(['message' => 'composer ' . $command . ' завершился с кодом ' . $code . '.']);
        } elseif ($preview) {
            $versions = $this->getInstalledVersions();
            $out('');
            $out('План обновления пакетов:');
            foreach ($packages as $package) {
                $current = $versions[$package] ?? 'не определена';
                $out($package . ': ' . $current . ' → ' . ($targets[$package] ?? $current));
            }
        }
        return $code;
    }

    /** @param callable(string): void $out */
    private function runFinish(callable $out): int
    {
        $php = $this->findPhp() ?: PHP_BINARY;
        $yii = $this->getYiiScript();
        if ($yii === null) {
            $out('Не найден консольный скрипт yii.');
            return 1;
        }
        $out('');
        $out('> ' . $php . ' ' . $yii . ' admin/update/finish');
        $code = $this->exec([$php, $yii, 'admin/update/finish'], $this->getProjectRoot(), [], $out);
        Settings::clearCache(self::STATE_SECTION);
        if ($code !== 0) {
            $this->updateState(['message' => 'Миграции или пост-обработка завершились с кодом ' . $code . '.']);
        } else {
            $this->updateState(['finish_pending' => false]);
        }
        return $code;
    }

    /**
     * Пост-шаги после замены файлов: миграции, кэш, версия.
     * Выполняется в свежем процессе (`admin/update/finish`).
     *
     * @param callable(string): void $out
     */
    public function finish(callable $out): int
    {
        $out('Установленная версия модуля: ' . Module::VERSION);

        $out('Применяю миграции модуля...');
        $result = Yii::$app->runAction('migrate/up', [
            'migrationPath' => Module::getInstance()->getMigrationPaths(),
            'migrationNamespaces' => [],
            'interactive' => false,
        ]);
        if (is_int($result) && $result !== 0) {
            $out('Миграции завершились с кодом ' . $result . '.');
            return $result;
        }

        try {
            Yii::$app->cache->flush();
            $out('Кэш приложения очищен.');
        } catch (\Throwable $e) {
            $out('Не удалось очистить кэш: ' . $e->getMessage());
        }
        if (Yii::$app->authManager && method_exists(Yii::$app->authManager, 'invalidateCache')) {
            Yii::$app->authManager->invalidateCache();
        }

        if (!Yii::$app->settings->set('GENERAL', 'version', Module::VERSION, 'string')) {
            $out('Не удалось сохранить установленную версию.');
            return 1;
        }
        $this->updateState(['version_to' => Module::VERSION, 'finish_pending' => false]);
        $out('Версия ' . Module::VERSION . ' сохранена в настройках.');
        return 0;
    }

    /**
     * Запускает процесс и построчно передаёт вывод в $out.
     *
     * @param string[]              $args
     * @param array<string, string> $env
     * @param callable(string): void $out
     */
    private function exec(array $args, string $cwd, array $env, callable $out): int
    {
        // Массив аргументов — без командной оболочки; stdin — сразу закрытый канал (на Windows нет /dev/null)
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $fullEnv = array_merge(getenv() ?: [], $env);
        $process = proc_open($args, $descriptors, $pipes, $cwd, $fullEnv);
        if (!is_resource($process)) {
            $out('Не удалось запустить: ' . implode(' ', $args));
            return 1;
        }
        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        // Код выхода из первого proc_get_status(), который увидел завершение: в PHP < 8.3 только он
        // настоящий, а proc_close() после него возвращает -1
        $exitCode = null;
        $buffers = ['', ''];
        while (true) {
            $read = [$pipes[1], $pipes[2]];
            $write = null;
            $except = null;
            $changed = @stream_select($read, $write, $except, 1);
            if ($changed === false) {
                break;
            }
            foreach ($read as $stream) {
                $idx = $stream === $pipes[1] ? 0 : 1;
                $chunk = (string)fread($stream, 8192);
                if ($chunk === '') {
                    continue;
                }
                $buffers[$idx] .= $chunk;
                while (($pos = strpos($buffers[$idx], "\n")) !== false) {
                    $out(rtrim(substr($buffers[$idx], 0, $pos), "\r"));
                    $buffers[$idx] = substr($buffers[$idx], $pos + 1);
                }
            }
            $status = proc_get_status($process);
            if (!$status['running'] && $exitCode === null) {
                $exitCode = (int)$status['exitcode'];
            }
            if (!$status['running'] && feof($pipes[1]) && feof($pipes[2])) {
                break;
            }
        }
        foreach ($buffers as $rest) {
            if ($rest !== '') {
                $out(rtrim($rest, "\r"));
            }
        }
        fclose($pipes[1]);
        fclose($pipes[2]);

        return self::exitCode($exitCode, proc_close($process));
    }

    /**
     * Код завершения процесса: тот, что увидел proc_get_status(), иначе — результат proc_close().
     *
     * @param int|null $fromStatus exitcode из первого proc_get_status() с running = false (null — не видел)
     * @param int      $fromClose  результат proc_close()
     */
    public static function exitCode(?int $fromStatus, int $fromClose): int
    {
        if ($fromStatus !== null && $fromStatus >= 0) {
            return $fromStatus;
        }
        if ($fromStatus === null) {
            return $fromClose;
        }

        // proc_get_status() отдал -1: процесс убит сигналом — это не успех
        return $fromClose > 0 ? $fromClose : 1;
    }
}
