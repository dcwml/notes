# AGENTS.md

笔记应用后端 API。**Slim 4 + PHP 8.x（建议 8.5）+ MySQL（PDO）**，2026-12-19 从 ThinkPHP 6 重写而来（旧实现在 git 历史）。前后端分离，前端仓库在 `../notes-web`（Vue 3 + Vite）。

## 常用命令

```sh
composer install                  # 安装依赖
php -S 0.0.0.0:8000 -t public public/router.php   # 启动开发服务器（无需 PHP 8.1 了，直接用系统 PHP 8.5）
composer test                     # 跑全部测试（phpunit，65 个用例）
```

- 数据库：`.env`（参考 `.env.example`）。新库执行 `database/schema.sql`；旧 ThinkPHP 库只需执行 `database/migrations/` 下的增量脚本。
- **APP_KEY**（`.env`，base64 的 32 字节，`php -r 'echo base64_encode(random_bytes(32));'` 生成）：验证器密钥的加密密钥，缺失时启动直接报错。**丢失则库里已存密钥不可解，务必另行备份**；docker 部署经 compose `environment` 注入。
- Docker 部署：`docker/docker-compose.yml`（PHP 8.5-apache 镜像 + MySQL 8），上线流程见记忆/部署文档：推 GitHub → 推服务器裸仓库 `/opt/notes` → `/srv/notes` 拉取。

## 目录结构

- `public/index.php` — 唯一入口；`public/router.php` — 内置服务器路由脚本；`public/.htaccess` — Apache 重写
- `src/Application.php` — 装配器：配置、依赖、中间件栈、路由全在这里
- `src/Action/` — 控制器（UserAction / NoteAction / CategoryAction / OtpAction）
- `src/Repository/` — 数据访问，全部 PDO 预编译语句
- `src/Service/AuthService.php` — 登录/token 签发与校验/改密码
- `src/Middleware/` — CorsMiddleware（最外层）、AuthMiddleware、RateLimitMiddleware
- `src/Validation/Validator.php` — 链式校验器；`src/Security/` — RateLimiter（固定窗口限流，文件存储）+ Crypto（sodium 加密，验证器密钥用）
- `src/Support/` — Like（LIKE 转义）、Base32（RFC 4648 解码）、Totp（RFC 6238，只生成不校验）
- `src/Http/Responder.php` — 统一响应
- `database/` — schema.sql + 增量迁移 SQL；`docker/` — 部署；`tests/` — 单元 + 集成测试

## 统一响应契约（重要）

所有接口返回 `{"code": int, "msg": string, "data": mixed}`，HTTP 状态码与 code 一致：

- `code=0` 成功；`400` 参数错误；`401` 未登录/登录失效（msg 统一「请先登录」或「用户名或密码错误」）；`403`；`404` 资源不存在或越权（**越权一律按不存在处理**，不再区分「not found / not found.」）；`405`；`429` 限流；`500` 服务器错误（生产环境不泄露内部信息）。
- 前端以 `code !== 0` 判定失败。

## 路由一览

```
POST /register                      注册（限流 5 次/小时/IP）
POST /login                         登录，成功返回 {token, id, name, email}（限流 10 次/5 分钟/IP）
POST /logout                        登出（吊销当前 token）
POST /user/change-password          改密码（成功后吊销该用户全部 token）
POST /note/get_list                 侧边栏扁平数组：分类在前(id/parent_id/name)、笔记在后(id/category_id/title/status/时间)
POST /note/save                     id=0 新建 / id>0 更新（title≤120，content≤15000）
POST /note/get | /note/delete       详情 / 软删除（status=1）
GET  /note/search                   ?keyword&category_id&limit(1-100)&page，LIKE 已做 %_ 通配符转义
POST /category/list|create|rename|move
GET  /otp/list                       验证器列表：服务端算好当前码，返回 {list: [{id, issuer, account, digits, period, algorithm, code, expires_in}]}
POST /otp/create                     新增条目（secret 必须是 Base32，解码后 10-128 字节；支持 digits 6/8、period 15-120、SHA1/SHA256/SHA512）
POST /otp/update | /otp/delete       只改供应商/账号（换密钥=删除重建）/ 软删除（status=1）
POST /otp/preview                    试算当前验证码（录入时和真机对码用，不落库）
GET  /otp/secret                     ?id= 查看密钥原文 + otpauth URI（换手机/备份用，secret 只有这一个出口）
GET  /health                        健康检查（无需登录）
```

除 /register、/login、/health 外都要求 `Authorization: Bearer <token>`。

## 认证机制（与旧版完全不同）

- **无 Session、无 client-id**。登录签发 64 位随机 token（`random_bytes(32)`），库里 `user_token` 表只存 sha256 哈希，默认 30 天过期。
- 登录失败对外统一「用户名或密码错误」，真实原因（用户不存在/被禁用/密码错误）只写 error_log——防账号枚举。
- 改密码后全部 token 失效，前端需重新登录。
- CSRF 天然免疫（token 在请求头而非 Cookie）。

## 安全约定（改动时必须遵守）

1. 所有 SQL 必须走 PDO 预编译；用户输入进 LIKE 前用 `App\Support\Like::escape()` 转义。
2. 所有资源操作先校验 `user_id` 归属，不匹配返回 404（不泄露存在性）。
3. CORS 只回显 `CORS_ORIGINS` 白名单里的 Origin（旧版反射任意 Origin 是漏洞，勿回退）。
4. 新增对外输入一律过 `Validator`，新字段要补测试。
5. 生产环境 `APP_DEBUG=false`（错误只返回通用文案，细节进 error_log）。
6. 分类移动要防环（不能移到自己子孙节点，CategoryAction::move 已实现）。
7. 验证器密钥（`otp_account.secret`，varbinary）必须经 `App\Security\Crypto`（sodium secretbox + APP_KEY）加密落库，明文不落库；列表/详情响应不带 secret，明文唯一出口是 `GET /otp/secret`。otpauth:// 链接解析在前端做，后端只收规范化 Base32。

## 测试

- 单元：Validator / RateLimiter（可注入时钟）/ Like / Env / Base32（RFC 4648 向量）/ Totp（RFC 6238 附录 B 向量）/ Crypto。
- 集成：不起 HTTP 服务，直接 `$app->handle($request)` 打真实 MySQL（`notes_test` 库，每个用例自动重建表）。
- 跑测试前本机 MySQL 必须在运行；可用 `TEST_DB_*` 环境变量覆盖连接。

## PHP 版本说明

本机默认 `php` 是 8.5，本项目（Slim 4.16）可直接跑。历史上 TP6 需要 PHP 8.1（brew `php@8.1`）——重写后不再需要，但注意不要把 TP6 的启动命令抄回来。
