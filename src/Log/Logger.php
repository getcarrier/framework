<?php

declare(strict_types=1);

namespace Carrier\Log;

use Carrier\Config\BbsConfig;
use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;
use Tempest\Container\Singleton;

use function Tempest\env;

/**
 * Minimal PSR-3 logger: coloured lines on the console, plain lines in storage/logs/carrier.log.
 * The minimum level comes from LOG_LEVEL.
 */
#[Singleton]
final class Logger extends AbstractLogger
{
    private const array LEVELS = [
        LogLevel::DEBUG => 0, LogLevel::INFO => 1, LogLevel::NOTICE => 2, LogLevel::WARNING => 3,
        LogLevel::ERROR => 4, LogLevel::CRITICAL => 5, LogLevel::ALERT => 6, LogLevel::EMERGENCY => 7,
    ];

    private const array COLORS = [
        LogLevel::DEBUG => '90', LogLevel::INFO => '36', LogLevel::NOTICE => '32', LogLevel::WARNING => '33',
        LogLevel::ERROR => '31', LogLevel::CRITICAL => '1;31', LogLevel::ALERT => '1;31', LogLevel::EMERGENCY => '1;41',
    ];

    /** @var resource|null */
    private $file = null;

    public bool $console = false;

    private string $minimum;

    public function __construct(BbsConfig $config)
    {
        $this->minimum = strtolower((string) env('LOG_LEVEL', LogLevel::INFO));
        $path = $config->storage('logs/carrier.log');

        if ($path !== '') {
            is_dir(dirname($path)) || mkdir(dirname($path), 0o775, true);
            $this->file = @fopen($path, 'ab') ?: null;
        }
    }

    public function log($level, \Stringable|string $message, array $context = []): void
    {
        $level = (string) $level;

        if ((self::LEVELS[$level] ?? 0) < (self::LEVELS[$this->minimum] ?? 0)) {
            return;
        }

        $message = $this->interpolate((string) $message, $context);
        $time = date('Y-m-d H:i:s');

        if ($this->file !== null) {
            fwrite($this->file, sprintf("[%s] %s: %s\n", $time, strtoupper($level), $message));
        }

        if ($this->console) {
            fwrite(STDERR, sprintf(
                "\e[90m%s\e[0m \e[%sm%-7s\e[0m %s\n",
                date('H:i:s'),
                self::COLORS[$level] ?? '0',
                strtoupper($level),
                $message,
            ));
        }
    }

    /** @param array<string, mixed> $context */
    private function interpolate(string $message, array $context): string
    {
        $replace = [];

        foreach ($context as $key => $value) {
            $replace['{' . $key . '}'] = match (true) {
                $value instanceof \Throwable => $value::class . ': ' . $value->getMessage(),
                is_scalar($value), $value instanceof \Stringable => (string) $value,
                default => json_encode($value, JSON_UNESCAPED_SLASHES) ?: '',
            };
        }

        $message = strtr($message, $replace);

        if (isset($context['exception']) && $context['exception'] instanceof \Throwable) {
            $e = $context['exception'];
            $message .= sprintf(' [%s: %s at %s:%d]', $e::class, $e->getMessage(), $e->getFile(), $e->getLine());
        }

        return $message;
    }
}
