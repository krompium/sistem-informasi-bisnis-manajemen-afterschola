<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Task;
use App\Models\TaskUpdate;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** GitHub Webhook receiver for Developer Project Management: syncs push commits & PRs referencing #<task_id> or TASK-<id>. */
class GitHubWebhookController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $secret = trim((string) config('services.github.webhook_secret', ''));
        $signature = (string) $request->header('X-Hub-Signature-256', '');
        if ($secret === '' || $signature === '') {
            abort(403, 'Signature GitHub tidak valid.');
        }

        $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $secret);
        if (! hash_equals($expected, $signature)) {
            abort(403, 'Signature GitHub tidak cocok.');
        }

        $event = (string) $request->header('X-GitHub-Event', 'push');
        $payload = $request->all();
        $recorded = 0;

        if ($event === 'push') {
            $branch = basename((string) ($payload['ref'] ?? 'main'));
            foreach ((array) ($payload['commits'] ?? []) as $commit) {
                $msg = (string) ($commit['message'] ?? '');
                $sha = substr((string) ($commit['id'] ?? ''), 0, 7);
                $author = (string) ($commit['author']['name'] ?? 'GitHub');
                $url = (string) ($commit['url'] ?? '');
                foreach ($this->extractTaskIds($msg) as $taskId) {
                    $note = "[GitHub Push:{$branch}] {$sha} oleh {$author}: ".strtok($msg, "\n").($url !== '' ? " ({$url})" : '');
                    if ($this->appendUpdate($taskId, $note, $url ?: null)) {
                        $recorded++;
                    }
                }
            }
        } elseif ($event === 'pull_request') {
            $pr = (array) ($payload['pull_request'] ?? []);
            $action = (string) ($payload['action'] ?? 'opened');
            $title = (string) ($pr['title'] ?? '');
            $body = (string) ($pr['body'] ?? '');
            $prUrl = (string) ($pr['html_url'] ?? '');
            $prNum = (string) ($pr['number'] ?? '');
            foreach ($this->extractTaskIds($title.' '.$body) as $taskId) {
                $note = "[GitHub PR #{$prNum} {$action}] {$title}".($prUrl !== '' ? " ({$prUrl})" : '');
                if ($this->appendUpdate($taskId, $note, $prUrl ?: null)) {
                    $recorded++;
                }
            }
        }

        return response()->json([
            'message' => 'Webhook GitHub diproses.',
            'event' => $event,
            'updates_recorded' => $recorded,
        ]);
    }

    /** @return array<int, int> */
    private function extractTaskIds(string $text): array
    {
        preg_match_all('/(?:TASK-|#)(\d+)/i', $text, $matches);
        return array_values(array_unique(array_map('intval', $matches[1] ?? [])));
    }

    private function appendUpdate(int $taskId, string $note, ?string $githubUrl): bool
    {
        $task = Task::find($taskId);
        if (! $task) {
            return false;
        }
        $userId = $task->assignee_id ?: User::role('management')->value('id') ?: User::value('id');
        if (! $userId) {
            return false;
        }
        TaskUpdate::create([
            'task_id' => $task->id,
            'user_id' => $userId,
            'note' => mb_substr($note, 0, 1000),
        ]);
        if ($githubUrl && ! $task->github_url) {
            $task->update(['github_url' => mb_substr($githubUrl, 0, 255)]);
        }

        return true;
    }
}
