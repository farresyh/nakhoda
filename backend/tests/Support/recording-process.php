<?php

// Not an Artisan command: only this sanitized, gated helper can start test workers.
require __DIR__.'/recording-bootstrap.php';

use App\Http\Controllers\RecordingAnalysisController;
use App\Models\RecordingAnalysis;
use App\Models\User;
use App\Services\RecordingAnalysisLifecycle;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

try {
    $command = $argv[1] ?? '';
    if (! in_array($command, ['confirm', 'claim', 'analysis', 'worker', 'worker-timeout'], true)) {
        throw new RuntimeException('Command not allowed.');
    }
    $app = recordingBoot();
    $root = recordingTestRoot();
    $manifest = json_decode(file_get_contents($root.'/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
    $argument = $argv[2] ?? '';
    $index = $argv[3] ?? '';
    if (! ctype_digit($index)) {
        throw new RuntimeException('Invalid barrier identity.');
    }
    if (in_array($command, ['claim', 'analysis'], true)) {
        if (! ctype_digit($argument) || ! in_array((int) $argument, $manifest['recording_ids'], true)) {
            throw new RuntimeException('Recording ID not allowlisted.');
        }
        $recording = RecordingAnalysis::findOrFail((int) $argument);
        if (! in_array($recording->agent_id, $manifest['agent_ids'], true)) {
            throw new RuntimeException('Agent ID not allowlisted.');
        }
    }
    if ($command === 'confirm') {
        if (! in_array($argument, ['same', 'first', 'second'], true)) {
            throw new RuntimeException('Synthetic upload identity not allowed.');
        }
        $agent = User::findOrFail($manifest['agent_ids'][0]);
    }
    if ($command !== 'worker-timeout') {
        touch($root.'/barrier-ready-'.$index);
        $until = microtime(true) + 15;
        while (! is_file($root.'/barrier-go')) {
            clearstatcache();
            if (microtime(true) > $until) {
                throw new RuntimeException('Barrier timed out.');
            }
            usleep(10000);
        }
    }
    $result = ['pid' => getmypid()];
    if ($command === 'confirm') {
        $request = Request::create('/integration', 'POST', ['object_key' => 'recording-analyses/'.$agent->organization_id.'/'.$agent->id.'/'.$argument.'.wav', 'label' => 'Synthetic confirmation']);
        $request->setUserResolver(fn () => $agent);
        try {
            $response = app()->call([new RecordingAnalysisController, 'store'], ['request' => $request]);
            $result += ['status' => $response->getStatusCode(), 'id' => $response->getData(true)['recording_analysis']['id']];
        } catch (HttpException $exception) {
            $result += ['status' => $exception->getStatusCode()];
        }
    } elseif ($command === 'claim') {
        $result['won'] = app(RecordingAnalysisLifecycle::class)->claimTranscription($recording, $recording->processing_token) !== null;
    } elseif ($command === 'analysis') {
        $token = (string) Str::uuid();
        try {
            app(RecordingAnalysisLifecycle::class)->startAnalysis($recording, $token, $recording->analysis_version);
            $status = 200;
        } catch (HttpException $exception) {
            $status = $exception->getStatusCode();
        }
        $result += ['status' => $status, 'token' => $token];
    } else {
        $processed = 0;
        $startedAt = null;
        $finishedAt = null;
        Event::listen(JobProcessing::class, function () use (&$startedAt) {
            $startedAt = microtime(true);
        });
        Event::listen(JobProcessed::class, function () use (&$processed, &$finishedAt) {
            $processed++;
            $finishedAt = microtime(true);
        });
        Artisan::call('queue:work', ['connection' => 'recordings', '--queue' => 'recordings',
            '--max-jobs' => 1, '--stop-when-empty' => true, '--tries' => 1, '--timeout' => 10, '--sleep' => 0]);
        $result += ['processed' => $processed, 'started_at' => $startedAt, 'finished_at' => $finishedAt];
    }
    echo json_encode($result, JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $exception) {
    // No provider messages, object keys or tokens in helper error output.
    fwrite(STDERR, 'Integration helper failed: '.$exception::class.' at '.$exception->getFile().':'.$exception->getLine().PHP_EOL);
    exit(2);
}
