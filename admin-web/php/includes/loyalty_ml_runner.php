<?php

declare(strict_types=1);

/**
 * Optional: run ml/loyalty_ml/pipeline.py from the admin UI (localhost / trusted admins only).
 */
function loyalty_ml_run_pipeline_web(): array
{
    $cfg = admin_config();
    $lm  = $cfg['loyalty_ml'] ?? [];
    if (empty($lm['allow_web_trigger'])) {
        return [
            'ok'      => false,
            'message' => 'Web trigger is disabled. Enable loyalty_ml.allow_web_trigger in config or run python pipeline.py locally.',
        ];
    }

    $py     = trim((string) ($lm['python_executable'] ?? 'python'));
    $script = trim((string) ($lm['pipeline_script'] ?? ''));
    if ($py === '' || $script === '' || !is_file($script)) {
        return [
            'ok'      => false,
            'message' => 'Python or pipeline script path is invalid. Check loyalty_ml in config.',
        ];
    }

    $cwd = dirname($script);
    if (!is_dir($cwd)) {
        return ['ok' => false, 'message' => 'Pipeline working directory missing.'];
    }

    $cmd = escapeshellarg($py) . ' ' . escapeshellarg($script);
    $desc = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];

    $proc = @proc_open($cmd, $desc, $pipes, $cwd, null);
    if (!is_resource($proc)) {
        return ['ok' => false, 'message' => 'Could not start Python process. Check PHP permissions and python on PATH.'];
    }

    fclose($pipes[0]);
    $stdout = (string) stream_get_contents($pipes[1]);
    $stderr = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($proc);

    if ($code !== 0) {
        $tail = trim($stderr !== '' ? $stderr : $stdout);
        $tail = $tail !== '' ? (': ' . mb_substr($tail, 0, 500)) : '';

        return ['ok' => false, 'message' => 'Pipeline exited with error' . $tail];
    }

    return ['ok' => true, 'message' => 'Scoring finished. Latest batch is loaded below.'];
}
