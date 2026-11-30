DROP DATABASE IF EXISTS alahed_db;
CREATE DATABASE alahed_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE alahed_db;

CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  full_name VARCHAR(100) NOT NULL,
  student_id VARCHAR(50) NOT NULL UNIQUE,
  phone VARCHAR(20) NOT NULL,
  email VARCHAR(120) NOT NULL UNIQUE,
  university ENUM(
    'الجامعة الهاشمية',
    'جامعة الزرقاء الخاصة',
    'جامعة الزيتونة الأردنية',
    'جامعة البلقاء التطبيقية (البوليتكنك)',
    'جامعة آل البيت'
  ) NOT NULL,
  password VARCHAR(255) NOT NULL,
  role ENUM('student', 'uni_admin', 'super_admin') DEFAULT 'student',
  account_status ENUM('pending', 'approved') DEFAULT 'pending',
  unlocked_level INT DEFAULT 1,
  eval_status ENUM('studying', 'pending', 'completed_all') DEFAULT 'studying',
  submitted_at VARCHAR(50) DEFAULT '-',
  reset_code VARCHAR(10) DEFAULT NULL,
  reset_expires DATETIME DEFAULT NULL
);

CREATE TABLE user_progress (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  task_id VARCHAR(20) NOT NULL,
  UNIQUE KEY unique_user_task (user_id, task_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

INSERT INTO users (full_name, student_id, phone, email, university, password, role, account_status, unlocked_level)
VALUES ('المسؤول العام', 'admin', '0790000000', 'admin@alahed.org', 'الجامعة الهاشمية', '1234', 'super_admin', 'approved', 3);