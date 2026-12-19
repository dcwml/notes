<?php

declare(strict_types=1);

namespace App\Http;

use Slim\Psr7\Response;

/**
 * 统一响应契约：{"code": int, "msg": string, "data": mixed}
 *
 * code=0 表示成功；非 0 时 HTTP 状态码与 code 保持一致（400/401/403/404/405/429/500）。
 * 前端以 code !== 0 判定失败，以 msg 作为错误提示文案。
 */
final class Responder
{
    public static function ok(mixed $data = null): Response
    {
        return self::json(['code' => 0, 'msg' => 'ok', 'data' => $data], 200);
    }

    public static function fail(int $code, string $msg): Response
    {
        return self::json(['code' => $code, 'msg' => $msg, 'data' => null], $code);
    }

    private static function json(array $payload, int $status): Response
    {
        $response = new Response($status);
        $response->getBody()->write(
            (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        );

        return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
    }
}
