-- ==========================================
-- QUIZ FUNNEL SAAS DATABASE SCHEMA (v1)
-- ==========================================

CREATE DATABASE IF NOT EXISTS `quiz_saas`;
USE `quiz_saas`;

-- 1. Tenants (Agency Clients)
CREATE TABLE `clients` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `slug` VARCHAR(100) NOT NULL UNIQUE, -- E.g., 'acme-corp' (used for ?c=acme-corp)
  `company_name` VARCHAR(255) NOT NULL,
  `whatsapp_number` VARCHAR(50) NOT NULL,
  
  -- Brand White-labeling
  `brand_color` VARCHAR(20) DEFAULT '#2563eb',
  `logo_url` VARCHAR(255) DEFAULT '',
  
  -- Tracking & Integrations
  `meta_pixel_id` VARCHAR(50) DEFAULT '',
  `meta_capi_token` TEXT DEFAULT NULL,
  `webhook_url` VARCHAR(255) DEFAULT '', -- For Zapier/CRM
  -- Sub-Account Portal Access
  `client_username` VARCHAR(100) DEFAULT NULL UNIQUE,
  `client_password_hash` VARCHAR(255) DEFAULT NULL,
  `client_password_plain` VARCHAR(255) DEFAULT NULL,
  `notification_email` VARCHAR(255) DEFAULT NULL,
  `allow_designer` TINYINT(1) DEFAULT 0,
  `module_type` VARCHAR(20) DEFAULT 'chat',
  `welcome_text` TEXT DEFAULT NULL,
  
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2. Dynamic Questions Builder
CREATE TABLE `questions` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `client_id` INT NOT NULL,
  `question_text` TEXT NOT NULL,
  `question_type` VARCHAR(20) DEFAULT 'choice',
  `options_json` JSON NOT NULL, -- [{'text': '...', 'score': 5, 'flag': false}]
  `order_index` INT NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`client_id`) REFERENCES `clients`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. Lead Capture Data
CREATE TABLE `leads` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `client_id` INT NOT NULL,
  `name` VARCHAR(255) NOT NULL,
  `email` VARCHAR(255) NOT NULL,
  `phone` VARCHAR(50) NOT NULL,
  `score` INT NOT NULL DEFAULT 0,
  `tier` VARCHAR(20) NOT NULL, -- HIGH, MID, LOW
  
  -- Raw Data & Analytics
  `answers_json` JSON NOT NULL,
  `utm_source` VARCHAR(100) DEFAULT '',
  `utm_medium` VARCHAR(100) DEFAULT '',
  `utm_campaign` VARCHAR(100) DEFAULT '',
  `landing_url` VARCHAR(500) DEFAULT '',
  `referrer` VARCHAR(500) DEFAULT '',
  
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`client_id`) REFERENCES `clients`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ==========================================
-- DUMMY DATA INJECTION FOR TESTING
-- ==========================================

-- Insert 'Demo Academy' Client
INSERT INTO `clients` (`slug`, `company_name`, `whatsapp_number`, `brand_color`, `client_username`, `client_password_hash`) 
VALUES ('demo', 'Demo Training Academy', '919876543210', '#2563eb', 'demo', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'); -- password: password

-- Fetch the Client ID (will be 1 if fresh DB)
SET @demo_id = LAST_INSERT_ID();

-- Insert Demo Questions
INSERT INTO `questions` (`client_id`, `question_text`, `options_json`, `order_index`) VALUES
(@demo_id, 'Before we begin, what is your current background?', '[{"text": "Working professional seeking change", "score": 5}, {"text": "Recent graduate looking for a job", "score": 4}, {"text": "Student exploring options", "score": 3}, {"text": "Other / Not relevant", "score": 1}]', 1),
(@demo_id, 'Understood. Based on that, what is the main goal you are trying to achieve right now?', '[{"text": "Get a high-paying tech job / salary hike", "score": 5}, {"text": "Learn a specific skill for my current role", "score": 4}, {"text": "Start my own business / freelance", "score": 4}, {"text": "Just browsing / exploring", "score": 1, "disqualifyFlag": true}]', 2),
(@demo_id, 'Got it. When are you looking to realistically start seeing results?', '[{"text": "Right now / This week", "score": 5}, {"text": "Within 1-2 months", "score": 4}, {"text": "Within 6 months", "score": 3}, {"text": "No rush", "score": 1}]', 3),
(@demo_id, 'To hit that timeline, how many hours per week can you actually commit to upskilling?', '[{"text": "15+ hours", "score": 5}, {"text": "10-15 hours", "score": 4}, {"text": "5-10 hours", "score": 3}, {"text": "Under 5 hours", "score": 1}]', 4),
(@demo_id, 'What do you feel is your biggest bottleneck or challenge right now?', '[{"text": "Lack of the right skills or guidance", "score": 5}, {"text": "I apply to jobs but get no interviews", "score": 5}, {"text": "Stuck in a low-growth job", "score": 4}, {"text": "Not sure what field to choose", "score": 2}]', 5),
(@demo_id, 'What is your monthly budget for career development and premium resources?', '[{"text": "₹10,000+", "score": 5}, {"text": "₹5,000 - ₹10,000", "score": 4}, {"text": "Under ₹5,000", "score": 2}, {"text": "No budget / Free resources only", "score": 1, "disqualifyFlag": true}]', 6),
(@demo_id, 'Have you tried to learn these skills or taken courses in the past?', '[{"text": "Yes, but didn\'t complete / lacked mentor", "score": 5}, {"text": "Yes, currently learning but stuck", "score": 4}, {"text": "No, this is my first time", "score": 3}]', 7),
(@demo_id, 'Final question: What specific outcome matters most to you from an Academy program?', '[{"text": "Guaranteed Job placement / Interviews", "score": 5}, {"text": "Building a strong portfolio", "score": 4}, {"text": "Getting an industry certification", "score": 3}, {"text": "Just learning the fundamentals", "score": 2}]', 8);
