<?php

declare(strict_types=1);

namespace App\Action;

use App\Http\Responder;
use App\Repository\OtpRepository;
use App\Security\Crypto;
use App\Support\Base32;
use App\Support\Totp;
use App\Validation\Validator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * 验证器（TOTP）：列表 / 新增 / 改名 / 删除 / 试算 / 查看密钥
 *
 * 密钥加密落库、明文只通过 /otp/secret 显式下发；列表响应只含 30 秒有效的验证码。
 */
final class OtpAction
{
    /** Base32 密钥解码后的字节长度范围（80-1024 bit，覆盖主流服务） */
    private const SECRET_MIN_BYTES = 10;
    private const SECRET_MAX_BYTES = 128;

    public function __construct(
        private readonly OtpRepository $otps,
        private readonly Crypto $crypto,
    ) {
    }

    /**
     * GET /otp/list：全部条目 + 当前验证码 + 剩余秒数
     */
    public function list(ServerRequestInterface $request): ResponseInterface
    {
        $userId = (int) $request->getAttribute('user_id');
        $now = time();

        $list = [];
        foreach ($this->otps->listByUser($userId) as $row) {
            $list[] = $this->withCurrentCode($row, $this->crypto->decrypt((string) $row['secret']), $now);
        }

        return Responder::ok(['list' => $list]);
    }

    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody() ?? [];
        $v = $this->validate($body, withLabels: true);
        if (!$v->validate()) {
            return Responder::fail(400, $v->firstError());
        }

        $secret = $this->normalizeSecret($v->str('secret'));
        if ($secret === null) {
            return Responder::fail(400, '密钥格式不正确（需 Base32，解码后 10-128 字节）');
        }

        $id = $this->otps->insert(
            (int) $request->getAttribute('user_id'),
            $v->str('issuer'),
            $v->str('account'),
            $this->crypto->encrypt($secret),
            $v->intValue('digits', 6),
            $v->intValue('period', 30),
            $v->str('algorithm', 'SHA1'),
        );

        return Responder::ok(['id' => $id]);
    }

    /**
     * 只改展示信息（供应商/账号）；换密钥走删除重建，避免半更新状态
     */
    public function update(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody() ?? [];
        $v = Validator::make($body)
            ->field('id', '条目ID')->required()->int()->between(1, 9999999)
            ->field('issuer', '供应商')->required()->min(1)->max(120)
            ->field('account', '账号')->required()->min(1)->max(120);
        if (!$v->validate()) {
            return Responder::fail(400, $v->firstError());
        }

        $userId = (int) $request->getAttribute('user_id');
        $entry = $this->findOwned($v->intValue('id'), $userId);
        if ($entry === null) {
            return Responder::fail(404, '条目不存在');
        }
        $this->otps->updateLabel($v->intValue('id'), $v->str('issuer'), $v->str('account'));

        return Responder::ok();
    }

    public function delete(ServerRequestInterface $request): ResponseInterface
    {
        $v = Validator::make($request->getParsedBody() ?? [])
            ->field('id', '条目ID')->required()->int()->between(1, 9999999);
        if (!$v->validate()) {
            return Responder::fail(400, $v->firstError());
        }

        $userId = (int) $request->getAttribute('user_id');
        $entry = $this->findOwned($v->intValue('id'), $userId);
        if ($entry === null) {
            return Responder::fail(404, '条目不存在');
        }
        $this->otps->softDelete($v->intValue('id'));

        return Responder::ok();
    }

    /**
     * POST /otp/preview：录入时试算验证码，供用户和真机对码确认，不落库
     */
    public function preview(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody() ?? [];
        $v = $this->validate($body, withLabels: false);
        if (!$v->validate()) {
            return Responder::fail(400, $v->firstError());
        }

        $secret = $this->normalizeSecret($v->str('secret'));
        if ($secret === null) {
            return Responder::fail(400, '密钥格式不正确（需 Base32，解码后 10-128 字节）');
        }

        return Responder::ok($this->computeCode($secret, $v->intValue('digits', 6), $v->intValue('period', 30), $v->str('algorithm', 'SHA1')));
    }

    /**
     * GET /otp/secret?id=：查看密钥原文（换手机/备份用）
     */
    public function secret(ServerRequestInterface $request): ResponseInterface
    {
        $v = Validator::make($request->getQueryParams())
            ->field('id', '条目ID')->required()->int()->between(1, 9999999);
        if (!$v->validate()) {
            return Responder::fail(400, $v->firstError());
        }

        $userId = (int) $request->getAttribute('user_id');
        $entry = $this->findOwned($v->intValue('id'), $userId);
        if ($entry === null) {
            return Responder::fail(404, '条目不存在');
        }

        $secret = $this->crypto->decrypt((string) $entry['secret']);
        $digits = (int) $entry['digits'];
        $period = (int) $entry['period'];
        $algorithm = (string) $entry['algorithm'];
        $issuer = (string) $entry['issuer'];
        $account = (string) $entry['account'];

        return Responder::ok([
            'secret' => $secret,
            'otpauth_uri' => Totp::otpauthUri($issuer, $account, $secret, $digits, $period, $algorithm),
        ]);
    }

    /**
     * create / preview 共用的校验规则（$withLabels 控制是否要求供应商和账号字段）
     */
    private function validate(array $body, bool $withLabels): Validator
    {
        $v = Validator::make($body);
        if ($withLabels) {
            $v->field('issuer', '供应商')->required()->min(1)->max(120)
                ->field('account', '账号')->required()->min(1)->max(120);
        }
        $v->field('secret', '密钥')->required()->max(255)
            ->field('digits', '验证码位数')->int()->in([6, 8])
            ->field('period', '步长秒数')->int()->between(15, 120)
            ->field('algorithm', '算法')->in(Totp::ALGORITHMS);

        return $v;
    }

    /**
     * id 归属校验：不存在 / 非本人 / 已删除一律返回 null（对外统一 404）
     */
    private function findOwned(int $id, int $userId): ?array
    {
        $entry = $this->otps->findById($id);
        if ($entry === null || (int) $entry['user_id'] !== $userId || (int) $entry['status'] !== 0) {
            return null;
        }

        return $entry;
    }

    /**
     * 规范化并校验 Base32 密钥；不合法返回 null
     */
    private function normalizeSecret(string $input): ?string
    {
        $secret = Base32::normalize($input);
        if (preg_match('/^[A-Z2-7]+$/', $secret) !== 1) {
            return null;
        }
        $raw = Base32::decode($secret);
        if ($raw === '' || strlen($raw) < self::SECRET_MIN_BYTES || strlen($raw) > self::SECRET_MAX_BYTES) {
            return null;
        }

        return $secret;
    }

    private function withCurrentCode(array $row, string $secret, int $now): array
    {
        $digits = (int) $row['digits'];
        $period = (int) $row['period'];
        $algorithm = (string) $row['algorithm'];

        return [
            'id' => (int) $row['id'],
            'issuer' => (string) $row['issuer'],
            'account' => (string) $row['account'],
            'digits' => $digits,
            'period' => $period,
            'algorithm' => $algorithm,
        ] + $this->computeCode($secret, $digits, $period, $algorithm, $now);
    }

    /**
     * @return array{code: string, expires_in: int}
     */
    private function computeCode(string $secret, int $digits, int $period, string $algorithm, ?int $now = null): array
    {
        return [
            'code' => Totp::code($secret, $now, $period, $digits, $algorithm),
            'expires_in' => Totp::expiresIn($period, $now),
        ];
    }
}
