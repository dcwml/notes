-- 笔记应用完整建表脚本（新库初始化用）。已有旧库只需执行 migrations/ 下的增量脚本。
-- 字符集统一 utf8mb4。

CREATE TABLE IF NOT EXISTS `user` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(50) COLLATE utf8mb4_general_ci NOT NULL,
  `email` varchar(100) COLLATE utf8mb4_general_ci NOT NULL,
  `password` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `status` int NOT NULL DEFAULT '0' COMMENT '0 未激活 1 已激活 2 禁止登录 4 已删除',
  `last_login_time` datetime DEFAULT NULL,
  `failed_login_count` int DEFAULT '0',
  `last_failed_login_time` datetime DEFAULT NULL,
  `last_login_ip` varchar(50) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `create_time` datetime DEFAULT NULL,
  `update_time` datetime DEFAULT NULL,
  `info` text COLLATE utf8mb4_general_ci,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `note` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int DEFAULT '0' COMMENT '用户ID',
  `category_id` int DEFAULT '0' COMMENT '分类（文件夹）ID',
  `title` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT '' COMMENT '标题',
  `content` text COLLATE utf8mb4_unicode_ci COMMENT '内容',
  `status` int DEFAULT '0' COMMENT '状态。0 正常，1 已删除。',
  `create_time` datetime DEFAULT NULL COMMENT '创建时间',
  `update_time` datetime DEFAULT NULL COMMENT '更新时间',
  PRIMARY KEY (`id`),
  KEY `idx_user_status` (`user_id`, `status`),
  KEY `idx_category_id` (`category_id`),
  KEY `idx_update_time` (`update_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `category` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int DEFAULT '0' COMMENT '用户ID',
  `parent_id` int DEFAULT '0' COMMENT '父级ID',
  `name` varchar(255) COLLATE utf8mb4_general_ci DEFAULT '' COMMENT '标题',
  `create_time` datetime DEFAULT NULL,
  `update_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_user_parent` (`user_id`, `parent_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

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

CREATE TABLE IF NOT EXISTS `otp_account` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL COMMENT '用户ID',
  `issuer` varchar(120) COLLATE utf8mb4_general_ci NOT NULL DEFAULT '' COMMENT '供应商，如 GitHub',
  `account` varchar(120) COLLATE utf8mb4_general_ci NOT NULL DEFAULT '' COMMENT '账号（邮箱/用户名）',
  `secret` varbinary(512) NOT NULL COMMENT 'Base32 密钥经 Crypto(sodium) 加密后落库，明文不落库',
  `digits` int NOT NULL DEFAULT '6' COMMENT '验证码位数：6 或 8',
  `period` int NOT NULL DEFAULT '30' COMMENT '时间步长秒数（15-120）',
  `algorithm` varchar(16) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'SHA1' COMMENT 'SHA1/SHA256/SHA512',
  `status` int NOT NULL DEFAULT '0' COMMENT '0 正常，1 已删除',
  `create_time` datetime DEFAULT NULL,
  `update_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_user_status` (`user_id`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='TOTP 验证器条目';
