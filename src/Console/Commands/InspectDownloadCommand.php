<?php

namespace HytaleTools\HytaleModManager\Console\Commands;

use HytaleTools\HytaleModManager\Domain\Failure;
use HytaleTools\HytaleModManager\Services\ArchiveValidator;
use HytaleTools\HytaleModManager\Services\CurseForge;
use HytaleTools\HytaleModManager\Services\Downloader;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Throwable;

class InspectDownloadCommand extends Command
{
    protected $signature = 'hmm:inspect-download {project} {file}';
    protected $description = 'Verify an authorized archive download in temporary storage without changing server files';

    public function handle(CurseForge $api, Downloader $downloader, ArchiveValidator $validator): int
    {
        $path = null;
        $stage = 'api_metadata';
        try {
            $project = filter_var($this->argument('project'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $id = filter_var($this->argument('file'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$project || !$id) {
                throw new Failure('invalid_request');
            }
            $file = $api->file($project, $id, true);
            if (!is_int($file['fileLength'] ?? null) || $file['fileLength'] < 1 || $file['fileLength'] > 134217728) {
                throw new Failure('download_limit');
            }
            $this->line('File metadata: OK');
            $stage = 'api_download_authorization';
            $url = $api->downloadUrl($project, $id);
            $this->line('Download authorization: OK');
            $stage = 'cdn_download';
            $path = $downloader->download($url, $file['fileLength']);
            $this->line('Archive download: OK');
            $stage = 'archive_validation';
            $validator->validate($path, $file);
            $this->info('Integrity and archive validation: OK. No server files were changed.');
            return self::SUCCESS;
        } catch (Throwable $error) {
            $this->error('Stage: '.$stage);
            $this->error('Reason: '.($error instanceof Failure ? $error->reason : 'internal_error'));
            $this->line('Exception class: '.get_class($error));
            if ($error instanceof Failure) {
                foreach (array_intersect_key($error->context, array_flip(['exception_class', 'curl_code', 'http_status'])) as $key => $value) {
                    $this->line($key.': '.$value);
                }
            }
            return self::FAILURE;
        } finally {
            if (is_string($path) && is_file($path)) {
                File::delete($path);
            }
        }
    }
}
