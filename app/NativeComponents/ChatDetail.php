<?php

namespace App\NativeComponents;

use App\Models\AuthToken;
use App\NativeComponents\Concerns\DisplaysLocalTime;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Native\Mobile\AsyncTask;
use Native\Mobile\Edge\NativeComponent;
use Native\Mobile\Facades\Dialog;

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
    }

    public function navTitle(): string
    {
        return $this->name;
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
