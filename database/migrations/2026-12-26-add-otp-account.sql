-- 新增验证器（TOTP）功能的 otp_account 表。旧库只需执行一次。
-- 依赖 APP_KEY 环境变量（base64 的 32 字节）：php -r 'echo base64_encode(random_bytes(32));'
-- APP_KEY 用于加密 secret 列，丢失则已有密钥不可解，务必备份。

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
