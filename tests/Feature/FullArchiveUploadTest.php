<?php

use App\Services\FullArchiveService;
use Aws\CommandInterface;
use Aws\Result;
use Aws\S3\Exception\S3Exception;
use Aws\S3\S3Client;
use GuzzleHttp\Promise\Create;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;

/** Lädt 3 Teile hoch; $fail(Teil, Versuch) bestimmt, was scheitert. Gibt die Aufrufe zurück. */
function uploadWith(callable $fail): array
{
    $calls = $tries = [];
    $client = new S3Client(['region' => 'x', 'version' => 'latest', 'credentials' => ['key' => 'a', 'secret' => 'b'], 'retries' => 0,
        'handler' => function (CommandInterface $cmd) use (&$calls, &$tries, $fail) {
            $part = $cmd['PartNumber'] ?? null;
            $calls[] = $cmd->getName().($part ? " $part" : '');
            if ($part && $fail($part, $tries[$part] = ($tries[$part] ?? 0) + 1)) {
                return Create::rejectionFor(new S3Exception('weg', $cmd, ['code' => 'SlowDown']));
            }

            return Create::promiseFor(new Result($cmd->getName() === 'CreateMultipartUpload' ? ['UploadId' => 'u1'] : ['ETag' => '"e"']));
        }]);
    $disk = Mockery::mock()->shouldReceive('getClient')->andReturn($client)->shouldReceive('path')->andReturnArg(0)->getMock();
    Storage::shouldReceive('disk')->with('s3')->andReturn($disk);
    config(['filesystems.disks.s3.bucket' => 'b']);
    Sleep::fake();

    $file = tempnam(sys_get_temp_dir(), 'wfarch');
    $part = (new ReflectionClassConstant(FullArchiveService::class, 'PART_SIZE'))->getValue();
    $h = fopen($file, 'r+');
    ftruncate($h, $part * 2 + 10); // leere Datei ohne Platzbedarf
    fclose($h);
    $error = null;
    try {
        (new ReflectionMethod(FullArchiveService::class, 'upload'))->invoke(app(FullArchiveService::class), $file, 'archive/full/t/x.zip');
    } catch (Throwable $e) {
        $error = $e;
    } finally {
        unlink($file);
    }

    return [$calls, $error];
}

it('sends only the missing part again', function () {
    [$calls, $error] = uploadWith(fn ($part, $try) => $part === 2 && $try <= 2);

    expect($error)->toBeNull()
        ->and(array_count_values($calls))->toMatchArray(['UploadPart 1' => 1, 'UploadPart 2' => 3, 'UploadPart 3' => 1, 'CompleteMultipartUpload' => 1])
        ->and($calls)->not->toContain('AbortMultipartUpload')
        ->and(Cache::get('full-archive:upload'))->toBeNull();
});

it('leaves nothing behind when a part never arrives', function () {
    [$calls, $error] = uploadWith(fn ($part) => $part === 3);

    expect($error)->not->toBeNull()
        ->and(end($calls))->toBe('AbortMultipartUpload')
        ->and($calls)->not->toContain('CompleteMultipartUpload')
        ->and(Cache::get('full-archive:upload'))->toBeNull();
});
