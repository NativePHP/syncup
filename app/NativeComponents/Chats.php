<?php

namespace App\NativeComponents;

use App\Models\AuthToken;
use App\NativeComponents\Concerns\DisplaysLocalTime;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Native\Mobile\AsyncTask;
use Native\Mobile\Edge\NativeComponent;
use Native\Mobile\Facades\Dialog;

class Chats extends NativeComponent
{
    use DisplaysLocalTime;

    public array $chats = [];

    public bool $loading = true;

    public function mount(): void
    {
        $token = AuthToken::current();

        AsyncTask::dispatch(static function () use ($token) {
            return Http::withToken($token)
                ->acceptJson()
                ->get(config('services.syncup.base_url') . '/chats')
                ->json('data', []);
        })->finished(function (array $chats) {
            $this->chats = array_map(fn (array $chat) => $this->formatChat($chat), $chats);
            $this->loading = false;
        })->failed(function () {
            $this->loading = false;
            Dialog::toast("Couldn't load your chats.");
        });
    }

    private function formatChat(array $chat): array
    {
        $last = $chat['last_message'] ?? null;

        return [
            'id' => $chat['id'],
            'name' => $chat['name'],
            'lastMessage' => $last ? $this->preview($chat, $last) : 'No messages yet',
            'time' => $last ? $this->listTime($this->localTime($last['created_at'])) : '',
            'hasUnread' => $chat['has_unread'],
        ];
    }

    private function preview(array $chat, array $last): string
    {
        return $chat['is_group']
            ? $last['sender_name'] . ': ' . $last['body']
            : $last['body'];
    }

    private function listTime(Carbon $at): string
    {
        return match (true) {
            $at->isToday() => $at->format('g:i A'),
            $at->isYesterday() => 'Yesterday',
            $at->gt(now()->subWeek()) => $at->format('D'),
            default => $at->format('M j'),
        };
    }

    public function navTitle(): string
    {
        return 'Chats';
    }

    public function render(): \Illuminate\View\View
    {
        return view('native.chats');
    }
}
