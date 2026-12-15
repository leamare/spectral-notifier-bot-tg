<?php

use Psr\Http\Message\ResponseInterface;
use React\Http\Browser;
use React\Promise\PromiseInterface;

/**
 * Minimal Telegram Bot API client for the methods this notifier uses.
 * Async via react/http Browser on the default event loop.
 */
class TelegramClient
{
    private Browser $browser;

    public function __construct(string $token, ?Browser $browser = null)
    {
        $base = 'https://api.telegram.org/bot' . $token . '/';
        $this->browser = ($browser ?? new Browser())->withBase($base);
    }

    /**
     * @param array<string, mixed> $params
     * @return PromiseInterface<mixed>
     */
    public function request(string $method, array $params = []): PromiseInterface
    {
        return $this->browser
            ->post($method, ['Content-Type' => 'application/json'], json_encode($params, JSON_UNESCAPED_UNICODE))
            ->then(function (ResponseInterface $response) {
                $data = json_decode((string) $response->getBody(), true);
                if (!is_array($data)) {
                    throw new RuntimeException('Invalid Telegram API response');
                }
                if (empty($data['ok'])) {
                    $desc = $data['description'] ?? 'Telegram API error';
                    $code = $data['error_code'] ?? 0;
                    throw new RuntimeException($desc, (int) $code);
                }
                return $data['result'] ?? null;
            });
    }

    /**
     * @return PromiseInterface<array>
     */
    public function sendMessage($chatId, string $text, bool $silent = false, bool $html = false): PromiseInterface
    {
        return $this->request('sendMessage', [
            'chat_id' => $chatId,
            'text' => $text,
            'disable_notification' => $silent,
            'parse_mode' => $html ? 'HTML' : 'MarkdownV2',
        ]);
    }

    /**
     * @param array<string, mixed> $params
     * @return PromiseInterface<list<array>>
     */
    public function getUpdates(array $params = []): PromiseInterface
    {
        return $this->request('getUpdates', $params);
    }

    /**
     * @return PromiseInterface<bool|array>
     */
    public function setWebhook(string $url): PromiseInterface
    {
        return $this->request('setWebhook', ['url' => $url]);
    }

    /**
     * @return PromiseInterface<bool|array>
     */
    public function deleteWebhook(): PromiseInterface
    {
        return $this->request('deleteWebhook');
    }
}
