<?php

declare(strict_types=1);

namespace App;

use App\Action\CategoryAction;
use App\Action\NoteAction;
use App\Action\OtpAction;
use App\Action\UserAction;
use App\Http\Responder;
use App\Middleware\AuthMiddleware;
use App\Middleware\CorsMiddleware;
use App\Middleware\RateLimitMiddleware;
use App\Repository\CategoryRepository;
use App\Repository\NoteRepository;
use App\Repository\OtpRepository;
use App\Repository\TokenRepository;
use App\Repository\UserRepository;
use App\Security\Crypto;
use App\Security\RateLimiter;
use App\Service\AuthService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\App;
use Slim\Exception\HttpMethodNotAllowedException;
use Slim\Exception\HttpNotFoundException;
use Slim\Factory\AppFactory;
use Throwable;

/**
 * 应用装配器：读取配置、组装依赖与路由。测试可传入覆盖配置。
 */
final class Application
{
    public static function create(?array $configOverride = null): App
    {
        self::loadEnv(dirname(__DIR__) . '/.env');
        $config = require dirname(__DIR__) . '/config/config.php';
        if ($configOverride !== null) {
            $config = array_replace_recursive($config, $configOverride);
        }

        date_default_timezone_set($config['app']['timezone']);

        $pdo = Database::connect($config['db']);
        $users = new UserRepository($pdo);
        $tokens = new TokenRepository($pdo);
        $notes = new NoteRepository($pdo);
        $categories = new CategoryRepository($pdo);
        $otps = new OtpRepository($pdo);
        $auth = new AuthService($users, $tokens, $config['auth']['token_ttl_days']);

        $userAction = new UserAction($auth, $users);
        $noteAction = new NoteAction($notes, $categories);
        $categoryAction = new CategoryAction($categories);
        $otpAction = new OtpAction($otps, Crypto::fromBase64($config['app']['app_key']));

        $limiter = new RateLimiter($config['runtime_path'] . '/ratelimit');
        $authMiddleware = new AuthMiddleware($auth, $users);
        $loginLimit = new RateLimitMiddleware($limiter, 'login', $config['rate_limit']['login']['max'], $config['rate_limit']['login']['window']);
        $registerLimit = new RateLimitMiddleware($limiter, 'register', $config['rate_limit']['register']['max'], $config['rate_limit']['register']['window']);

        $app = AppFactory::create();
        // 中间件是栈式（后 add 的先执行）：CORS 必须最外层，才能在路由判定 405 之前拦下 OPTIONS 预检
        $app->addBodyParsingMiddleware();
        $app->addRoutingMiddleware();
        self::registerErrorMiddleware($app, $config['app']['debug']);
        $app->add(new CorsMiddleware($config['cors']['origins']));

        $app->get('/health', static fn (): ResponseInterface => Responder::ok(['status' => 'up']));

        // 用户
        $app->post('/register', [$userAction, 'register'])->add($registerLimit);
        $app->post('/login', [$userAction, 'login'])->add($loginLimit);
        $app->post('/logout', [$userAction, 'logout'])->add($authMiddleware);
        $app->post('/user/change-password', [$userAction, 'changePassword'])->add($authMiddleware);

        // 笔记
        $app->post('/note/get_list', [$noteAction, 'getList'])->add($authMiddleware);
        $app->post('/note/save', [$noteAction, 'save'])->add($authMiddleware);
        $app->post('/note/get', [$noteAction, 'get'])->add($authMiddleware);
        $app->post('/note/delete', [$noteAction, 'delete'])->add($authMiddleware);
        $app->get('/note/search', [$noteAction, 'search'])->add($authMiddleware);

        // 分类
        $app->post('/category/list', [$categoryAction, 'list'])->add($authMiddleware);
        $app->post('/category/create', [$categoryAction, 'create'])->add($authMiddleware);
        $app->post('/category/rename', [$categoryAction, 'rename'])->add($authMiddleware);
        $app->post('/category/move', [$categoryAction, 'move'])->add($authMiddleware);

        // 验证器（TOTP）
        $app->get('/otp/list', [$otpAction, 'list'])->add($authMiddleware);
        $app->post('/otp/create', [$otpAction, 'create'])->add($authMiddleware);
        $app->post('/otp/update', [$otpAction, 'update'])->add($authMiddleware);
        $app->post('/otp/delete', [$otpAction, 'delete'])->add($authMiddleware);
        $app->post('/otp/preview', [$otpAction, 'preview'])->add($authMiddleware);
        $app->get('/otp/secret', [$otpAction, 'secret'])->add($authMiddleware);

        return $app;
    }

    private static function registerErrorMiddleware(App $app, bool $debug): void
    {
        $errorMiddleware = $app->addErrorMiddleware(false, false, false);
        // 第三个参数 handleSubclasses 必须显式打开，否则按 Throwable 注册匹配不到具体异常
        $errorMiddleware->setErrorHandler(\Throwable::class, static function (
            ServerRequestInterface $request,
            Throwable $exception,
        ) use ($debug): ResponseInterface {
            if ($exception instanceof HttpNotFoundException) {
                return Responder::fail(404, '接口不存在');
            }
            if ($exception instanceof HttpMethodNotAllowedException) {
                return Responder::fail(405, '请求方法不允许');
            }
            error_log(sprintf('[error] %s: %s in %s:%d', get_class($exception), $exception->getMessage(), $exception->getFile(), $exception->getLine()));

            // debug 关闭时不向客户端泄露任何内部细节
            return Responder::fail(500, $debug ? $exception->getMessage() : '服务器开小差了，请稍后再试');
        }, true);
    }

    private static function loadEnv(string $file): void
    {
        Env::load($file);
    }
}
