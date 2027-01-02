-- Skema MySQL untuk SIMLAB (Sistem Informasi Manajemen Laboratorium)
-- Mendukung Multi-Asprak, Audit Log Absensi, Bukti Izin/Sakit, & 5 Integrasi GitHub

CREATE DATABASE IF NOT EXISTS simlab_asprak CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE simlab_asprak;

CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nim_nip VARCHAR(40) NOT NULL UNIQUE,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(120) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('admin', 'dosen', 'asprak', 'praktikan') NOT NULL,
    department VARCHAR(120) DEFAULT 'Teknik Informatika',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    github_id VARCHAR(40) DEFAULT NULL,
    github_username VARCHAR(80) DEFAULT NULL,
    github_avatar_url VARCHAR(255) DEFAULT NULL,
    github_name VARCHAR(120) DEFAULT NULL,
    github_bio TEXT DEFAULT NULL,
    github_profile_url VARCHAR(255) DEFAULT NULL,
    github_repos_count INT DEFAULT NULL,
    github_top_languages TEXT DEFAULT NULL,
    github_synced_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE semesters (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(60) NOT NULL,
    academic_year VARCHAR(20) DEFAULT '',
    term ENUM('Ganjil', 'Genap') DEFAULT 'Ganjil',
    is_active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE courses (
    id INT AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(30) NOT NULL UNIQUE,
    name VARCHAR(150) NOT NULL,
    singkatan_repo VARCHAR(20) NULL UNIQUE,
    sks INT NOT NULL DEFAULT 1,
    semester_id INT NOT NULL,
    CONSTRAINT fk_courses_semester FOREIGN KEY (semester_id) REFERENCES semesters(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE classes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    course_id INT NOT NULL,
    class_name VARCHAR(120) NOT NULL,
    room VARCHAR(80) NOT NULL,
    schedule_day VARCHAR(30) NOT NULL,
    schedule_time VARCHAR(40) NOT NULL,
    dosen_id INT NOT NULL,
    asprak_id INT NOT NULL,
    weight_pretest INT NOT NULL DEFAULT 15,
    weight_practice INT NOT NULL DEFAULT 25,
    weight_report INT NOT NULL DEFAULT 35,
    weight_responsi INT NOT NULL DEFAULT 25,
    CONSTRAINT fk_classes_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
    CONSTRAINT fk_classes_dosen FOREIGN KEY (dosen_id) REFERENCES users(id),
    CONSTRAINT fk_classes_asprak FOREIGN KEY (asprak_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE class_asprak (
    id INT AUTO_INCREMENT PRIMARY KEY,
    class_id INT NOT NULL,
    asprak_id INT NOT NULL,
    is_lead TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_class_asprak (class_id, asprak_id),
    CONSTRAINT fk_ca_class FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
    CONSTRAINT fk_ca_user FOREIGN KEY (asprak_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE enrollments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    class_id INT NOT NULL,
    praktikan_id INT NOT NULL,
    responsi_score DECIMAL(5,2) DEFAULT NULL,
    final_score DECIMAL(5,2) DEFAULT NULL,
    final_grade VARCHAR(4) DEFAULT NULL,
    validation_status ENUM('draft', 'submitted', 'approved', 'revision') NOT NULL DEFAULT 'draft',
    dosen_note TEXT DEFAULT NULL,
    validated_by INT DEFAULT NULL,
    validated_at DATETIME DEFAULT NULL,
    UNIQUE KEY uq_enrollment (class_id, praktikan_id),
    CONSTRAINT fk_enroll_class FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
    CONSTRAINT fk_enroll_user FOREIGN KEY (praktikan_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_enroll_validator FOREIGN KEY (validated_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE modules (
    id INT AUTO_INCREMENT PRIMARY KEY,
    class_id INT NOT NULL,
    meeting_no INT NOT NULL,
    title VARCHAR(180) NOT NULL,
    description TEXT,
    file_path VARCHAR(255) DEFAULT NULL,
    original_filename VARCHAR(255) DEFAULT NULL,
    starter_repo_url VARCHAR(255) DEFAULT NULL,
    deadline VARCHAR(40) DEFAULT NULL,
    created_by INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_modules_class FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
    CONSTRAINT fk_modules_creator FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE sessions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    class_id INT NOT NULL,
    module_id INT DEFAULT NULL,
    session_date VARCHAR(30) NOT NULL,
    token VARCHAR(20) NOT NULL,
    is_open TINYINT(1) NOT NULL DEFAULT 1,
    bap_summary TEXT,
    bap_status ENUM('pending', 'verified') NOT NULL DEFAULT 'pending',
    asprak_signature_path VARCHAR(255) DEFAULT NULL,
    asprak_latitude DECIMAL(10,7) DEFAULT NULL,
    asprak_longitude DECIMAL(10,7) DEFAULT NULL,
    asprak_location_label VARCHAR(180) DEFAULT NULL,
    asprak_accuracy DECIMAL(8,2) DEFAULT NULL,
    created_by INT NOT NULL,
    verified_by INT DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_sessions_class FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
    CONSTRAINT fk_sessions_module FOREIGN KEY (module_id) REFERENCES modules(id) ON DELETE SET NULL,
    CONSTRAINT fk_sessions_creator FOREIGN KEY (created_by) REFERENCES users(id),
    CONSTRAINT fk_sessions_verifier FOREIGN KEY (verified_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE attendances (
    id INT AUTO_INCREMENT PRIMARY KEY,
    session_id INT NOT NULL,
    praktikan_id INT NOT NULL,
    status ENUM('hadir', 'izin', 'sakit', 'alpha') NOT NULL DEFAULT 'hadir',
    signature_path VARCHAR(255) DEFAULT NULL,
    selfie_path VARCHAR(255) DEFAULT NULL,
    proof_path VARCHAR(255) DEFAULT NULL,
    proof_original_name VARCHAR(255) DEFAULT NULL,
    latitude DECIMAL(10,7) DEFAULT NULL,
    longitude DECIMAL(10,7) DEFAULT NULL,
    location_label VARCHAR(180) DEFAULT NULL,
    location_accuracy DECIMAL(8,2) DEFAULT NULL,
    validation_status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    validated_by INT DEFAULT NULL,
    validated_at DATETIME DEFAULT NULL,
    validation_note VARCHAR(255) DEFAULT NULL,
    edited_by INT DEFAULT NULL,
    edited_at DATETIME DEFAULT NULL,
    checked_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_attendance (session_id, praktikan_id),
    CONSTRAINT fk_att_session FOREIGN KEY (session_id) REFERENCES sessions(id) ON DELETE CASCADE,
    CONSTRAINT fk_att_user FOREIGN KEY (praktikan_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_att_validator FOREIGN KEY (validated_by) REFERENCES users(id),
    CONSTRAINT fk_att_editor FOREIGN KEY (edited_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE attendance_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    attendance_id INT DEFAULT NULL,
    session_id INT NOT NULL,
    praktikan_id INT NOT NULL,
    old_status VARCHAR(20) DEFAULT NULL,
    new_status VARCHAR(20) NOT NULL,
    old_validation_status VARCHAR(20) DEFAULT NULL,
    new_validation_status VARCHAR(20) NOT NULL,
    note VARCHAR(255) DEFAULT '',
    changed_by INT NOT NULL,
    changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_log_session FOREIGN KEY (session_id) REFERENCES sessions(id) ON DELETE CASCADE,
    CONSTRAINT fk_log_user FOREIGN KEY (praktikan_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_log_editor FOREIGN KEY (changed_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE submissions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    module_id INT NOT NULL,
    praktikan_id INT NOT NULL,
    file_path VARCHAR(255) NOT NULL DEFAULT '',
    original_filename VARCHAR(255) NOT NULL DEFAULT '',
    repo_url VARCHAR(255) DEFAULT NULL,
    repo_full_name VARCHAR(160) DEFAULT NULL,
    repo_last_commit_at VARCHAR(40) DEFAULT NULL,
    repo_commit_count INT DEFAULT NULL,
    repo_submission_status ENUM('on_time', 'late', 'no_deadline') DEFAULT NULL,
    repo_checked_at DATETIME DEFAULT NULL,
    student_note TEXT,
    submitted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    pretest_score DECIMAL(5,2) DEFAULT NULL,
    practice_score DECIMAL(5,2) DEFAULT NULL,
    report_score DECIMAL(5,2) DEFAULT NULL,
    asprak_feedback TEXT,
    status ENUM('submitted', 'graded', 'revision') NOT NULL DEFAULT 'submitted',
    graded_by INT DEFAULT NULL,
    graded_at DATETIME DEFAULT NULL,
    UNIQUE KEY uq_submission (module_id, praktikan_id),
    CONSTRAINT fk_sub_module FOREIGN KEY (module_id) REFERENCES modules(id) ON DELETE CASCADE,
    CONSTRAINT fk_sub_user FOREIGN KEY (praktikan_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_sub_grader FOREIGN KEY (graded_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE assignments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    class_id INT NOT NULL,
    session_id INT DEFAULT NULL,
    module_id INT DEFAULT NULL,
    title VARCHAR(200) NOT NULL,
    description TEXT,
    attachment_path VARCHAR(255) DEFAULT NULL,
    attachment_name VARCHAR(255) DEFAULT NULL,
    attachment_link VARCHAR(255) DEFAULT NULL,
    deadline VARCHAR(40) DEFAULT NULL,
    allowed_submission_type ENUM('both', 'file', 'github') NOT NULL DEFAULT 'both',
    allow_late_submission TINYINT(1) NOT NULL DEFAULT 1,
    status ENUM('open', 'closed') NOT NULL DEFAULT 'open',
    is_locked TINYINT(1) NOT NULL DEFAULT 0,
    created_by INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_asg_class FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
    CONSTRAINT fk_asg_session FOREIGN KEY (session_id) REFERENCES sessions(id) ON DELETE SET NULL,
    CONSTRAINT fk_asg_module FOREIGN KEY (module_id) REFERENCES modules(id) ON DELETE SET NULL,
    CONSTRAINT fk_asg_creator FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE assignment_submissions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    assignment_id INT NOT NULL,
    praktikan_id INT NOT NULL,
    submission_type ENUM('file', 'github', 'both') NOT NULL DEFAULT 'file',
    file_path VARCHAR(255) DEFAULT NULL,
    original_filename VARCHAR(255) DEFAULT NULL,
    repo_url VARCHAR(255) DEFAULT NULL,
    repo_full_name VARCHAR(160) DEFAULT NULL,
    repo_last_commit_at VARCHAR(40) DEFAULT NULL,
    repo_commit_count INT DEFAULT NULL,
    repo_submission_status ENUM('on_time', 'late', 'no_deadline') DEFAULT NULL,
    org_repo_full_name VARCHAR(180) DEFAULT NULL,
    org_repo_url VARCHAR(255) DEFAULT NULL,
    collaborator_status VARCHAR(40) DEFAULT NULL,
    is_archived TINYINT(1) NOT NULL DEFAULT 0,
    archived_at DATETIME DEFAULT NULL,
    student_note TEXT,
    is_late TINYINT(1) NOT NULL DEFAULT 0,
    submitted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    score DECIMAL(5,2) DEFAULT NULL,
    asprak_feedback TEXT,
    status ENUM('submitted', 'late', 'graded', 'revision') NOT NULL DEFAULT 'submitted',
    graded_by INT DEFAULT NULL,
    graded_at DATETIME DEFAULT NULL,
    UNIQUE KEY uq_asg_sub (assignment_id, praktikan_id),
    CONSTRAINT fk_asgsub_asg FOREIGN KEY (assignment_id) REFERENCES assignments(id) ON DELETE CASCADE,
    CONSTRAINT fk_asgsub_user FOREIGN KEY (praktikan_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_asgsub_grader FOREIGN KEY (graded_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE sync_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    submission_id INT DEFAULT NULL,
    triggered_by INT DEFAULT NULL,
    action_type ENUM('single_sync', 'batch_sync', 'webhook', 'archive') NOT NULL,
    http_status INT DEFAULT NULL,
    duration_ms INT NOT NULL DEFAULT 0,
    status ENUM('success', 'failed') NOT NULL,
    message TEXT,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_synclog_sub FOREIGN KEY (submission_id) REFERENCES assignment_submissions(id) ON DELETE SET NULL,
    CONSTRAINT fk_synclog_user FOREIGN KEY (triggered_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;
