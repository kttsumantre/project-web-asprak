<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/env.php';

/**
 * Helper notifikasi ringan real-time untuk Discord Webhook & Telegram Bot.
 * Aman jika variabel .env belum diisi (langsung skip tanpa error/warning).
 */
function simlab_send_http_json(string $url, array $payload, int $timeoutSec = 4): array
{
    if (!function_exists('curl_init') || $url === '') {
        return ['ok' => false, 'code' => 0, 'message' => 'cURL tidak aktif atau URL kosong.'];
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => $timeoutSec,
        CURLOPT_CONNECTTIMEOUT => min(3, $timeoutSec),
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'User-Agent: SIMLAB-UP-Notifier/1.0',
        ],
    ]);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    if ($err !== '' || $raw === false) {
        return ['ok' => false, 'code' => $code, 'message' => $err !== '' ? $err : 'Gagal mengirim notifikasi'];
    }
    return ['ok' => ($code >= 200 && $code < 300), 'code' => $code, 'message' => 'OK'];
}

function send_discord_notification(string $title, string $description, int $color = 0x1266C5): array
{
    $webhookUrl = trim(simlab_env('DISCORD_WEBHOOK_URL', ''));
    if ($webhookUrl === '') {
        return ['skipped' => true, 'ok' => false, 'message' => 'DISCORD_WEBHOOK_URL kosong'];
    }

    return simlab_send_http_json($webhookUrl, [
        'username' => 'SIMLAB UP Bot',
        'embeds'   => [[
            'title'       => $title,
            'description' => $description,
            'color'       => $color,
            'footer'      => ['text' => 'SIMLAB UP • Universitas Pancasila'],
            'timestamp'   => gmdate('c'),
        ]],
    ], 4);
}

function send_telegram_notification(string $htmlMessage): array
{
    $botToken = trim(simlab_env('TELEGRAM_BOT_TOKEN', ''));
    $chatId   = trim(simlab_env('TELEGRAM_CHAT_ID', ''));
    if ($botToken === '' || $chatId === '') {
        return ['skipped' => true, 'ok' => false, 'message' => 'TELEGRAM_BOT_TOKEN / TELEGRAM_CHAT_ID kosong'];
    }

    $url = 'https://api.telegram.org/bot' . $botToken . '/sendMessage';
    return simlab_send_http_json($url, [
        'chat_id'                  => $chatId,
        'text'                     => $htmlMessage,
        'parse_mode'               => 'HTML',
        'disable_web_page_preview' => true,
    ], 4);
}

/**
 * Kirim notifikasi gabungan (Discord & Telegram) ketika ada push webhook GitHub yang valid.
 */
function notify_github_push(array $info): array
{
    $student    = (string)($info['student_name'] ?? 'Mahasiswa');
    $repo       = (string)($info['repo_full_name'] ?? '-');
    $assignment = (string)($info['assignment_title'] ?? 'Tugas');
    $commitAt   = (string)($info['commit_at'] ?? date('Y-m-d H:i:s'));
    $status     = (string)($info['status'] ?? 'no_deadline');
    $commits    = (int)($info['commit_count'] ?? 0);

    $statusText = match ($status) {
        'on_time' => 'On Time ✅',
        'late'    => 'Late ⚠️',
        default   => 'No Deadline ℹ️',
    };
    $embedColor = match ($status) {
        'on_time' => 0x15803D,
        'late'    => 0xB91C1C,
        default   => 0x1266C5,
    };

    $discordDesc = "**Mahasiswa:** {$student}\n"
        . "**Tugas:** {$assignment}\n"
        . "**Repo:** `{$repo}` (+{$commits} commit)\n"
        . "**Waktu Commit:** `{$commitAt}` WIB\n"
        . "**Status:** {$statusText}";

    $telegramText = "<b>[SIMLAB UP] Push GitHub Masuk</b>\n"
        . "<b>Mahasiswa:</b> " . htmlspecialchars($student, ENT_QUOTES, 'UTF-8') . "\n"
        . "<b>Tugas:</b> " . htmlspecialchars($assignment, ENT_QUOTES, 'UTF-8') . "\n"
        . "<b>Repo:</b> <code>" . htmlspecialchars($repo, ENT_QUOTES, 'UTF-8') . "</code> (+{$commits} commit)\n"
        . "<b>Waktu:</b> <code>" . htmlspecialchars($commitAt, ENT_QUOTES, 'UTF-8') . "</code> WIB\n"
        . "<b>Status:</b> {$statusText}";

    return [
        'discord'  => send_discord_notification('Push GitHub Masuk — SIMLAB UP', $discordDesc, $embedColor),
        'telegram' => send_telegram_notification($telegramText),
    ];
}
