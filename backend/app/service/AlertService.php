<?php

namespace app\service;

use RuntimeException;
use Throwable;

class AlertService
{
    public function send(string $title, string $message, ?string $webhook = null): array
    {
        $webhook = trim((string) ($webhook ?: env('ALERT_WEBHOOK', '')));
        if ($webhook === '') {
            return ['sent' => false, 'reason' => 'ALERT_WEBHOOK is not configured'];
        }
        if (!filter_var($webhook, FILTER_VALIDATE_URL)) {
            throw new RuntimeException('ALERT_WEBHOOK must be a valid URL');
        }
        if (str_starts_with($webhook, 'http://') && !str_starts_with($webhook, 'http://127.0.0.1')) {
            throw new RuntimeException('ALERT_WEBHOOK must use HTTPS');
        }

        $payload = [
            'msgtype' => 'text',
            'text' => [
                'content' => '[QMS] ' . $title . "\n" . mb_substr($message, 0, 1800),
            ],
        ];
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($body === false) {
            throw new RuntimeException('Unable to encode alert payload');
        }

        $curl = curl_init($webhook);
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
        ]);
        $response = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $error = curl_error($curl);
        curl_close($curl);

        if ($response === false || $error !== '' || $status < 200 || $status >= 300) {
            throw new RuntimeException('Alert webhook request failed: ' . ($error ?: 'HTTP ' . $status));
        }

        return ['sent' => true, 'status' => $status];
    }

    public function checkThresholds(array $metrics, ?string $webhook = null): array
    {
        $alerts = [];
        $errorRate = (float) ($metrics['error_rate'] ?? 0);
        $diskUsage = (float) ($metrics['disk_usage'] ?? 0);
        $slowQueries = (int) ($metrics['slow_queries'] ?? 0);
        $healthFailures = (int) ($metrics['health_failures'] ?? 0);
        $fpmQueue = (int) ($metrics['fpm_queue'] ?? 0);

        if ($errorRate > 2.0) {
            $alerts[] = sprintf('接口错误率 %.2f%% 超过 2%%', $errorRate);
        }
        if ($diskUsage > 80.0) {
            $alerts[] = sprintf('磁盘使用率 %.2f%% 超过 80%%', $diskUsage);
        }
        if ($slowQueries > 0) {
            $alerts[] = sprintf('慢查询数量 %d 大于 0', $slowQueries);
        }
        if ($healthFailures >= 2) {
            $alerts[] = sprintf('健康检查连续失败 %d 次', $healthFailures);
        }
        if ($fpmQueue > 0) {
            $alerts[] = sprintf('PHP-FPM 等待队列 %d 大于 0', $fpmQueue);
        }

        if ($alerts === []) {
            return ['triggered' => false, 'alerts' => [], 'sent' => false];
        }

        $message = implode("\n", $alerts);
        $result = $this->send('运维告警', $message, $webhook);
        return [
            'triggered' => true,
            'alerts' => $alerts,
            'sent' => (bool) $result['sent'],
            'delivery' => $result,
        ];
    }
}
