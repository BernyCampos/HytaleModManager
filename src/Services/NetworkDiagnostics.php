<?php

namespace HytaleTools\HytaleModManager\Services;

use HytaleTools\HytaleModManager\Domain\Failure;
use Illuminate\Http\Client\ConnectionException;
use Throwable;

final class NetworkDiagnostics
{
    public static function failure(Throwable $error, string $stage): Failure
    {
        if ($error instanceof Failure) {
            return $error;
        }
        $code = 0;
        for ($cause = $error, $depth = 0; $cause && $depth < 8; $cause = $cause->getPrevious(), $depth++) {
            if (method_exists($cause, 'getHandlerContext')) {
                $code = (int) ($cause->getHandlerContext()['errno'] ?? 0);
            }
            if (!$code && preg_match('/cURL error (\d+)/', $cause->getMessage(), $match)) {
                $code = (int) $match[1];
            }
            if ($code) {
                break;
            }
        }
        $reason = match ($code) {
            5, 6 => 'download_dns_failed', 28 => 'download_timeout',
            35, 51, 58, 60, 77, 83 => 'download_tls_failed', 7 => 'download_connect_failed',
            default => $error instanceof ConnectionException ? 'download_connect_failed' : 'download_internal_error',
        };
        if ($stage === 'api') {
            $reason = 'api_network_failed';
        }
        return new Failure($reason, ['stage' => $stage, 'exception_class' => get_class($error), 'curl_code' => $code]);
    }
}
