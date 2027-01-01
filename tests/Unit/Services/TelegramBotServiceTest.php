<?php

use App\Services\TelegramBotService;

test('commands are split from their arguments', function (string $text, array $expected) {
    expect(TelegramBotService::parseCommand($text))->toBe($expected);
})->with([
    ['/search mp_beach', ['/search', 'mp_beach']],
    ['/Search@wolffileseu_bot  mp beach ', ['/search', 'mp beach']],
    ["/player\nwahke", ['/player', 'wahke']],
    ['/start', ['/start', '']],
    ['', ['', '']],
]);

test('the bot token never reaches the log', function () {
    $text = TelegramBotService::withoutToken('cURL error 28 for https://api.telegram.org/bot123456:AAbb-Cc_dd/sendMessage');

    expect($text)->toBe('cURL error 28 for https://api.telegram.org/bot***/sendMessage');
});
