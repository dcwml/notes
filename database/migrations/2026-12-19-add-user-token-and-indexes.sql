-- 2026-12-19 后端重写（ThinkPHP 6 → Slim 4）增量迁移：
-- 1. 新增 user_token 登录令牌表（替代旧的 client-id 文件登录态）
-- 2. note/category 补索引
-- 旧库（含存量数据）只需执行本脚本一次（重复执行会因索引已存在而报错）。

CREATE TABLE IF NOT EXISTS `user_token` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL COMMENT '用户ID',
  `token_hash` char(64) COLLATE utf8mb4_general_ci NOT NULL COMMENT 'sha256(明文token)，明文不落库',
  `expires_at` datetime NOT NULL,
  `create_time` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_token_hash` (`token_hash`),
  KEY `idx_user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='登录 token（Bearer）';

ALTER TABLE `note`
  ADD INDEX `idx_user_status` (`user_id`, `status`),
  ADD INDEX `idx_category_id` (`category_id`),
  ADD INDEX `idx_update_time` (`update_time`);

ALTER TABLE `category`
  ADD INDEX `idx_user_parent` (`user_id`, `parent_id`);
