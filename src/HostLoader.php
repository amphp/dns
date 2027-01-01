<?php declare(strict_types=1);

namespace Amp\Dns;

use Amp\ForbidCloning;
use Amp\ForbidSerialization;

final class HostLoader
{
    use ForbidCloning;
    use ForbidSerialization;

    private readonly string $path;

    public function __construct(?string $path = null)
    {
        $this->path = $path ?? $this->getDefaultPath();
    }

    public function loadHosts(): array
    {
        try {
            $contents = $this->readFile($this->path);
        } catch (DnsConfigException) {
            return [];
        }

        $data = [];
        $address = null;

        $offset = 0;
        $length = \strlen($contents);
        while ($offset < $length) {
            $end = \strpos($contents, "\n", $offset);
            $line = \substr($contents, $offset, ($end === false ? $length : $end) - $offset);
            $offset += \strlen($line) + 1;

            // Strip inline comments; # starts a comment anywhere on the line.
            if (($commentStart = \strpos($line, "#")) !== false) {
                $line = \substr($line, 0, $commentStart);
            }

            $line = \trim($line);
            if ($line === '') {
                continue;
            }

            $parts = \preg_split('/\s+/', $line);
            \assert(\is_array($parts)); // For Psalm.

            // Reuse the validated address and its record type across consecutive entries.
            if (!isset($key) || $parts[0] !== $address) {
                if (!($ip = \inet_pton($parts[0]))) {
                    continue;
                }

                $address = $parts[0];
                $key = isset($ip[4]) ? DnsRecord::AAAA : DnsRecord::A;
            }

            for ($i = 1, $l = \count($parts); $i < $l; $i++) {
                try {
                    $normalizedName = normalizeName($parts[$i]);
                    $data[$key][$normalizedName] = $address;
                } catch (InvalidNameException) {
                    // ignore invalid entries
                }
            }
        }

        return $data;
    }

    public function readFile(string $path): string
    {
        \set_error_handler(static function (int $errno, string $message) use ($path) {
            throw new DnsConfigException("Could not read configuration file '{$path}' ({$errno}): $message");
        });

        try {
            // Blocking file access, but this file should be local and usually loaded only once.
            $contents = \file_get_contents($path);
        } finally {
            \restore_error_handler();
        }

        \assert(\is_string($contents)); // For Psalm, the error handler will throw for a false return case.

        return $contents;
    }

    private function getDefaultPath(): string
    {
        return \PHP_OS_FAMILY === 'Windows'
            ? 'C:\Windows\system32\drivers\etc\hosts'
            : '/etc/hosts';
    }
}
