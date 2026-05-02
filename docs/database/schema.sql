-- DevRef - Script de creacion de la base de datos
-- SGBD: MySQL / MariaDB
-- Generado a partir de las migraciones Doctrine del proyecto.

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `content_tag`;
DROP TABLE IF EXISTS `content_contribution`;
DROP TABLE IF EXISTS `section_contribution`;
DROP TABLE IF EXISTS `language_contribution`;
DROP TABLE IF EXISTS `favorite`;
DROP TABLE IF EXISTS `content`;
DROP TABLE IF EXISTS `section`;
DROP TABLE IF EXISTS `tag`;
DROP TABLE IF EXISTS `language`;
DROP TABLE IF EXISTS `user`;
DROP TABLE IF EXISTS `messenger_messages`;
DROP TABLE IF EXISTS `doctrine_migration_versions`;

SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE `language` (
    `id` INT AUTO_INCREMENT NOT NULL,
    `name` VARCHAR(100) NOT NULL,
    `slug` VARCHAR(100) NOT NULL,
    `description` LONGTEXT DEFAULT NULL,
    `is_active` TINYINT(1) NOT NULL,
    PRIMARY KEY (`id`)
) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB;

CREATE TABLE `section` (
    `id` INT AUTO_INCREMENT NOT NULL,
    `name` VARCHAR(100) NOT NULL,
    `slug` VARCHAR(100) NOT NULL,
    `sort_order` INT NOT NULL,
    `language_id` INT NOT NULL,
    INDEX `IDX_2D737AEF82F1BAF4` (`language_id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `FK_2D737AEF82F1BAF4`
        FOREIGN KEY (`language_id`) REFERENCES `language` (`id`)
) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB;

CREATE TABLE `content` (
    `id` INT AUTO_INCREMENT NOT NULL,
    `title` VARCHAR(200) NOT NULL,
    `type` VARCHAR(50) NOT NULL,
    `code_example` LONGTEXT DEFAULT NULL,
    `sort_order` INT NOT NULL,
    `section_id` INT NOT NULL,
    INDEX `IDX_FEC530A9D823E37A` (`section_id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `FK_FEC530A9D823E37A`
        FOREIGN KEY (`section_id`) REFERENCES `section` (`id`)
) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB;

CREATE TABLE `tag` (
    `id` INT AUTO_INCREMENT NOT NULL,
    `name` VARCHAR(100) NOT NULL,
    `slug` VARCHAR(100) NOT NULL,
    UNIQUE INDEX `UNIQ_389B783989D9B62` (`slug`),
    PRIMARY KEY (`id`)
) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB;

CREATE TABLE `content_tag` (
    `content_id` INT NOT NULL,
    `tag_id` INT NOT NULL,
    INDEX `IDX_B662E17684A0A3ED` (`content_id`),
    INDEX `IDX_B662E176BAD26311` (`tag_id`),
    PRIMARY KEY (`content_id`, `tag_id`),
    CONSTRAINT `FK_B662E17684A0A3ED`
        FOREIGN KEY (`content_id`) REFERENCES `content` (`id`) ON DELETE CASCADE,
    CONSTRAINT `FK_B662E176BAD26311`
        FOREIGN KEY (`tag_id`) REFERENCES `tag` (`id`) ON DELETE CASCADE
) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB;

CREATE TABLE `user` (
    `id` INT AUTO_INCREMENT NOT NULL,
    `email` VARCHAR(180) NOT NULL,
    `roles` JSON NOT NULL,
    `password` VARCHAR(255) NOT NULL,
    `username` VARCHAR(100) NOT NULL,
    `profile_picture` VARCHAR(255) DEFAULT NULL,
    `api_token` LONGTEXT DEFAULT NULL,
    `is_verified` TINYINT(1) DEFAULT 0 NOT NULL,
    `verification_token` VARCHAR(100) DEFAULT NULL,
    `reset_password_token` VARCHAR(100) DEFAULT NULL,
    `reset_password_token_expires_at` DATETIME DEFAULT NULL,
    `pending_email` VARCHAR(180) DEFAULT NULL,
    `email_change_token` VARCHAR(100) DEFAULT NULL,
    UNIQUE INDEX `UNIQ_IDENTIFIER_EMAIL` (`email`),
    PRIMARY KEY (`id`)
) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB;

CREATE TABLE `favorite` (
    `id` INT AUTO_INCREMENT NOT NULL,
    `created_at` DATETIME NOT NULL,
    `user_id` INT NOT NULL,
    `content_id` INT NOT NULL,
    INDEX `IDX_68C58ED9A76ED395` (`user_id`),
    INDEX `IDX_68C58ED984A0A3ED` (`content_id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `FK_68C58ED9A76ED395`
        FOREIGN KEY (`user_id`) REFERENCES `user` (`id`),
    CONSTRAINT `FK_68C58ED984A0A3ED`
        FOREIGN KEY (`content_id`) REFERENCES `content` (`id`)
) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB;

CREATE TABLE `language_contribution` (
    `id` INT AUTO_INCREMENT NOT NULL,
    `name` VARCHAR(255) NOT NULL,
    `slug` VARCHAR(255) NOT NULL,
    `description` LONGTEXT DEFAULT NULL,
    `status` VARCHAR(255) NOT NULL,
    `submitted_at` DATETIME NOT NULL,
    `reviewed_at` DATETIME DEFAULT NULL,
    `review_notes` LONGTEXT DEFAULT NULL,
    `submitted_by_id` INT NOT NULL,
    `reviewed_by_id` INT DEFAULT NULL,
    `approved_language_id` INT DEFAULT NULL,
    UNIQUE INDEX `UNIQ_CF398AC0989D9B62` (`slug`),
    INDEX `IDX_CF398AC079F7D87D` (`submitted_by_id`),
    INDEX `IDX_CF398AC0FC6B21F1` (`reviewed_by_id`),
    INDEX `IDX_CF398AC0B6384016` (`approved_language_id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `FK_CF398AC079F7D87D`
        FOREIGN KEY (`submitted_by_id`) REFERENCES `user` (`id`),
    CONSTRAINT `FK_CF398AC0FC6B21F1`
        FOREIGN KEY (`reviewed_by_id`) REFERENCES `user` (`id`),
    CONSTRAINT `FK_CF398AC0B6384016`
        FOREIGN KEY (`approved_language_id`) REFERENCES `language` (`id`)
) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB;

CREATE TABLE `section_contribution` (
    `id` INT AUTO_INCREMENT NOT NULL,
    `name` VARCHAR(255) NOT NULL,
    `slug` VARCHAR(255) NOT NULL,
    `sort_order` INT NOT NULL,
    `status` VARCHAR(255) NOT NULL,
    `submitted_at` DATETIME NOT NULL,
    `reviewed_at` DATETIME DEFAULT NULL,
    `review_notes` LONGTEXT DEFAULT NULL,
    `language_id` INT NOT NULL,
    `submitted_by_id` INT NOT NULL,
    `reviewed_by_id` INT DEFAULT NULL,
    `approved_section_id` INT DEFAULT NULL,
    INDEX `IDX_2A9983C782F1BAF4` (`language_id`),
    INDEX `IDX_2A9983C779F7D87D` (`submitted_by_id`),
    INDEX `IDX_2A9983C7FC6B21F1` (`reviewed_by_id`),
    INDEX `IDX_2A9983C77F00FD13` (`approved_section_id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `FK_2A9983C782F1BAF4`
        FOREIGN KEY (`language_id`) REFERENCES `language` (`id`),
    CONSTRAINT `FK_2A9983C779F7D87D`
        FOREIGN KEY (`submitted_by_id`) REFERENCES `user` (`id`),
    CONSTRAINT `FK_2A9983C7FC6B21F1`
        FOREIGN KEY (`reviewed_by_id`) REFERENCES `user` (`id`),
    CONSTRAINT `FK_2A9983C77F00FD13`
        FOREIGN KEY (`approved_section_id`) REFERENCES `section` (`id`)
) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB;

CREATE TABLE `content_contribution` (
    `id` INT AUTO_INCREMENT NOT NULL,
    `title` VARCHAR(255) NOT NULL,
    `type` VARCHAR(255) NOT NULL,
    `code_example` LONGTEXT DEFAULT NULL,
    `sort_order` INT NOT NULL,
    `status` VARCHAR(255) NOT NULL,
    `submitted_at` DATETIME NOT NULL,
    `reviewed_at` DATETIME DEFAULT NULL,
    `review_notes` LONGTEXT DEFAULT NULL,
    `section_id` INT NOT NULL,
    `submitted_by_id` INT NOT NULL,
    `reviewed_by_id` INT DEFAULT NULL,
    `approved_content_id` INT DEFAULT NULL,
    INDEX `IDX_EEBD12AAD823E37A` (`section_id`),
    INDEX `IDX_EEBD12AA79F7D87D` (`submitted_by_id`),
    INDEX `IDX_EEBD12AAFC6B21F1` (`reviewed_by_id`),
    INDEX `IDX_EEBD12AA2383BD84` (`approved_content_id`),
    PRIMARY KEY (`id`),
    CONSTRAINT `FK_EEBD12AAD823E37A`
        FOREIGN KEY (`section_id`) REFERENCES `section` (`id`),
    CONSTRAINT `FK_EEBD12AA79F7D87D`
        FOREIGN KEY (`submitted_by_id`) REFERENCES `user` (`id`),
    CONSTRAINT `FK_EEBD12AAFC6B21F1`
        FOREIGN KEY (`reviewed_by_id`) REFERENCES `user` (`id`),
    CONSTRAINT `FK_EEBD12AA2383BD84`
        FOREIGN KEY (`approved_content_id`) REFERENCES `content` (`id`)
) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB;

CREATE TABLE `messenger_messages` (
    `id` BIGINT AUTO_INCREMENT NOT NULL,
    `body` LONGTEXT NOT NULL,
    `headers` LONGTEXT NOT NULL,
    `queue_name` VARCHAR(190) NOT NULL,
    `created_at` DATETIME NOT NULL,
    `available_at` DATETIME NOT NULL,
    `delivered_at` DATETIME DEFAULT NULL,
    INDEX `IDX_75EA56E0FB7336F0E3BD61CE16BA31DBBF396750`
        (`queue_name`, `available_at`, `delivered_at`, `id`),
    PRIMARY KEY (`id`)
) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB;

CREATE TABLE `doctrine_migration_versions` (
    `version` VARCHAR(191) NOT NULL,
    `executed_at` DATETIME DEFAULT NULL,
    `execution_time` INT DEFAULT NULL,
    PRIMARY KEY (`version`)
) DEFAULT CHARACTER SET utf8mb3 COLLATE `utf8mb3_unicode_ci` ENGINE = InnoDB;
