<?php

namespace PhpstanUi;

use PHPStan\Analyser\Error;
use PHPStan\Command\AnalysisResult;
use PHPStan\Command\ErrorFormatter\ErrorFormatter;
use Symfony\Component\Console\Output\OutputInterface;

class UiErrorFormatter implements ErrorFormatter
{
    /** @var int */
    private $port;

    /** @var string */
    private $host;

    public function __construct(int $port = 8742, string $host = 'localhost')
    {
        $this->port = $port;
        $this->host = $host;
    }

    public function formatErrors(
        AnalysisResult $analysisResult,
        OutputInterface $output
    ): int {
        $files    = [];
        $byLevel  = ['error' => 0, 'warning' => 0];

        foreach ($analysisResult->getFileSpecificErrors() as $error) {
            $file = $error->getFile();

            if (!isset($files[$file])) {
                $files[$file] = [
                    'errors'   => 0,
                    'messages' => [],
                ];
            }

            $files[$file]['errors']++;

            $tip = null;
            if (method_exists($error, 'getTip')) {
                $tip = $error->getTip();
            }

            $identifier = null;
            if (method_exists($error, 'getIdentifier')) {
                $identifier = $error->getIdentifier();
            }

            $files[$file]['messages'][] = [
                'message'    => $error->getMessage(),
                'line'       => $error->getLine(),
                'ignorable'  => $error->canBeIgnored(),
                'tip'        => $tip,
                'identifier' => $identifier,
            ];

            $byLevel['error']++;
        }

        $notFileSpecific = [];
        foreach ($analysisResult->getNotFileSpecificErrors() as $err) {
            $notFileSpecific[] = is_string($err) ? $err : $err->getMessage();
            $byLevel['warning']++;
        }

        $payload = [
            'totals' => [
                'errors'       => $analysisResult->getTotalErrorsCount(),
                'file_errors'  => count($analysisResult->getFileSpecificErrors()),
                'files'        => count($files),
            ],
            'by_level'  => $byLevel,
            'files'     => $files,
            'errors'    => $notFileSpecific,
            'generated' => date('Y-m-d H:i:s'),
        ];

        $tmpFile = $this->getTmpFile();
        file_put_contents($tmpFile, json_encode($payload, JSON_PRETTY_PRINT));

        $url = "http://{$this->host}:{$this->port}";

        $output->writeln('');
        $output->writeln("<info>┌─────────────────────────────────────────┐</info>");
        $output->writeln("<info>│        PHPStan UI is ready               │</info>");
        $output->writeln("<info>│  {$url}  │</info>");
        $output->writeln("<info>│  Press Ctrl+C to stop the server.        │</info>");
        $output->writeln("<info>└─────────────────────────────────────────┘</info>");
        $output->writeln('');

        $this->openBrowser($url);
        $this->startServer();

        return $analysisResult->getTotalErrorsCount() > 0 ? 1 : 0;
    }

    private function getTmpFile(): string
    {
        return sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpstan-ui-result.json';
    }

    private function startServer(): void
    {
        $serverRoot = __DIR__ . '/../server';
        $routerFile = $serverRoot . '/router.php';
        $tmpFile    = $this->getTmpFile();

        // Pass tmp file path as env var so router.php can find it
        putenv('PHPSTAN_UI_RESULT=' . $tmpFile);

        passthru(
            PHP_BINARY
            . ' -S ' . escapeshellarg($this->host . ':' . $this->port)
            . ' -t ' . escapeshellarg($serverRoot)
            . ' ' . escapeshellarg($routerFile)
        );
    }

    private function openBrowser(string $url): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            popen('start ' . escapeshellarg($url), 'r');
        } elseif (PHP_OS_FAMILY === 'Darwin') {
            exec('open ' . escapeshellarg($url));
        } else {
            exec('xdg-open ' . escapeshellarg($url) . ' > /dev/null 2>&1 &');
        }
    }
}
