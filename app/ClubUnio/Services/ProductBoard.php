<?php

namespace App\ClubUnio\Services;

use RuntimeException;
use Throwable;

class ProductBoard
{
    public function enabled(): bool
    {
        return config('clubunio-platform-oidc.origin') === 'https://app.clubunio.com'
            && config('database.connections.clubunio.database') === 'clubunio_prod';
    }

    public function request(array $message): array
    {
        if (!$this->enabled()) throw new RuntimeException('offline');
        $stream = @stream_socket_client('unix:///run/clubunio-projects.sock', $errno, $error, 3);
        if (!$stream) throw new RuntimeException('offline');
        try {
            stream_set_timeout($stream, $message['op'] === 'sync' ? 160 : 25);
            $line = json_encode($message, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)."\n";
            for ($offset=0; $offset<strlen($line); $offset+=$sent) {
                $sent = fwrite($stream, substr($line, $offset));
                if (!$sent) throw new RuntimeException('offline');
            }
            $reply = json_decode((string) fgets($stream, 12000000), true);
        } catch (Throwable $e) {
            throw new RuntimeException('offline', 0, $e);
        } finally {
            fclose($stream);
        }
        if (($reply['ok'] ?? false) !== true || !is_array($reply['data'] ?? null)) {
            throw new RuntimeException(in_array($reply['error'] ?? '', ['stale','invalid'], true) ? $reply['error'] : 'offline');
        }

        return $reply['data'];
    }

    public function sync(array $plan): array
    {
        $tasks = [];
        foreach ($plan['tasks'] as $key=>$task) {
            unset($task['refs'], $task['id']);
            $task['ids'] = array_values($task['ids']);
            $tasks[$key] = $task;
        }
        $result = $this->request(['op'=>'sync','checked'=>$plan['checked'],'tasks'=>$tasks]);
        if (($result['count'] ?? null) !== count($tasks)) throw new RuntimeException('offline');

        return $result;
    }

    public function live(array $plan): array
    {
        $live = $this->request(['op'=>'list']);
        $rows = $live['tasks'] ?? [];
        if (!$rows || array_diff_key($plan['tasks'], $rows)) throw new RuntimeException('offline');
        foreach ($plan['modules'] as &$module) {
            $module['open'] = $module['urgent'] = 0;
        }
        unset($module);
        $plan['states'] = array_unique([...$plan['states'], 'working','cancelled']);
        foreach ($rows as $key=>&$task) {
            if ($task['id'] !== $key || !in_array($task['status'], $plan['states'], true)
                || !is_array($task['ids']) || array_diff($task['ids'],array_keys($plan['modules']))) {
                throw new RuntimeException('offline');
            }
            $task['refs'] = array_values($plan['tasks'][$key]['refs'] ?? []);
            $plan['groups'][\Illuminate\Support\Str::slug($task['group'])] = $task['group'];
            if (in_array($task['status'], ['done','cancelled'], true)) continue;
            foreach (array_unique($task['ids']) as $number) {
                $plan['modules'][$number]['open']++;
                if ($task['priority'] === 'P0') $plan['modules'][$number]['urgent']++;
            }
        }
        unset($task);
        $plan['tasks'] = $rows;
        $plan['project'] = $live['project'];

        return $plan;
    }
}
