<?php

namespace App\NativeComponents;

use App\Models\AuthToken;
use App\NativeComponents\Concerns\DisplaysLocalTime;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Native\Mobile\AsyncTask;
use Native\Mobile\Edge\NativeComponent;
use Native\Mobile\Facades\Dialog;
use NativePHP\Vibe\Facades\Vibe;

class ChatDetail extends NativeComponent
{
    use DisplaysLocalTime;

    public string $name = '';

    public array $messages = [];

    public string $draft = '';

    public int $currentUserId = 1;

    public bool $loading = true;

    public function mount(): void
    {
        $token = AuthToken::current();
        $id = $this->param('id');

        AsyncTask::dispatch(static function () use ($token, $id) {
            $response = Http::withToken($token)
                ->acceptJson()
                ->get(config('services.syncup.base_url').'/chats/'.$id);

            return ['data' => $response->json('data'), 'meta' => $response->json('meta')];
        })->finished(function (array $result) {
            $this->name = $result['data']['name'];
            $this->currentUserId = $result['meta']['current_user_id'];
            $this->messages = array_map(fn (array $m) => $this->formatMessage($m), $result['data']['messages']);
            $this->loading = false;
        })->failed(function () {
            $this->loading = false;
            Dialog::toast("Couldn't load this conversation.");
        });

        Vibe::private('chat.'.$this->param('id'))
            ->on('MessageSent', fn (object $e) => Dialog::toast($e->body));
    }

    public function navTitle(): string
    {
        return $this->name;
    }

    public function send(): void
    {
        $body = trim($this->draft);

        if ($body === '') {
            return;
        }

        $this->draft = '';

        $tempId = 'temp-' . uniqid();

        $this->messages[] = $this->formatMessage([
            'id' => $tempId,
            'user_id' => $this->currentUserId,
            'body' => $body,
            'created_at' => now()->toIso8601String(),
        ]);

        $token = AuthToken::current();
        $id = $this->param('id');

        AsyncTask::dispatch(static function () use ($token, $id, $body) {
            $response = Http::withToken($token)
                ->acceptJson()
                ->post(config('services.syncup.base_url') . '/chats/' . $id . '/messages', ['body' => $body]);

            return ['ok' => $response->successful(), 'data' => $response->json('data')];
        })->finished(function (array $result) use ($tempId, $body) {
            if (! $result['ok']) {
                $this->undoSend($tempId, $body);

                return;
            }

            $this->replaceMessage($tempId, $this->formatMessage($result['data']));
        })->failed(function () use ($tempId, $body) {
            $this->undoSend($tempId, $body);
        });
    }

    private function undoSend(string $tempId, string $body): void
    {
        $this->messages = array_values(
            array_filter($this->messages, fn (array $m) => $m['id'] !== $tempId)
        );

        $this->draft = $body;

        Dialog::toast("Couldn't send your message.");
    }

    private function replaceMessage(string $tempId, array $message): void
    {
        foreach ($this->messages as $i => $m) {
            if ($m['id'] === $tempId) {
                $this->messages[$i] = $message;

                return;
            }
        }
    }

    public function render(): \Illuminate\View\View
    {
        return view('native.chat-detail');
    }

    private function formatMessage(array $message): array
    {
        $at = $this->localTime($message['created_at']);

        return [
            'id' => $message['id'],
            'user_id' => $message['user_id'],
            'text' => $message['body'],
            'time' => $at->format('g:i A'),
            'date' => $this->dayLabel($at),
            'pending' => str_starts_with((string) $message['id'], 'temp-'),
        ];
    }

    private function dayLabel(Carbon $at): string
    {
        return match (true) {
            $at->isToday() => 'Today',
            $at->isYesterday() => 'Yesterday',
            default => $at->format('M j, Y'),
        };
    }
}
