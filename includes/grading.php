<?php
declare(strict_types=1);

/**
 * Modul perhitungan nilai akhir praktikum & badge status i18n.
 */
function score_to_letter(?float $score): ?string
{
    if ($score === null) {
        return null;
    }
    if ($score >= 85) return 'A';
    if ($score >= 80) return 'A-';
    if ($score >= 75) return 'B+';
    if ($score >= 70) return 'B';
    if ($score >= 65) return 'B-';
    if ($score >= 60) return 'C+';
    if ($score >= 55) return 'C';
    if ($score >= 45) return 'D';
    return 'E';
}

function grade_css_class(?string $letter): string
{
    if (!$letter) return 'badge-neutral';
    $prefix = strtoupper($letter[0]);
    return match ($prefix) {
        'A' => 'grade-A',
        'B' => 'grade-B',
        'C' => 'grade-C',
        default => 'grade-D',
    };
}

function validation_badge(string $status): string
{
    return match ($status) {
        'approved'  => '<span class="badge badge-success">' . e(t('badge_val_approved')) . '</span>',
        'submitted' => '<span class="badge badge-info">' . e(t('badge_val_submitted')) . '</span>',
        'revision'  => '<span class="badge badge-danger">' . e(t('badge_val_revision')) . '</span>',
        default     => '<span class="badge badge-neutral">' . e(t('badge_val_draft')) . '</span>',
    };
}

function submission_badge(string $status): string
{
    return match ($status) {
        'graded'   => '<span class="badge badge-success">' . e(t('badge_sub_graded')) . '</span>',
        'revision' => '<span class="badge badge-warning">' . e(t('badge_sub_revision')) . '</span>',
        default    => '<span class="badge badge-info">' . e(t('badge_sub_submitted')) . '</span>',
    };
}

function repo_status_badge(?string $status): string
{
    return match ($status) {
        'on_time'     => '<span class="badge badge-success">' . e(t('repo_on_time')) . '</span>',
        'late'        => '<span class="badge badge-danger">' . e(t('repo_late')) . '</span>',
        'no_deadline' => '<span class="badge badge-info">' . e(t('repo_no_deadline')) . '</span>',
        default       => '',
    };
}

function recalculate_enrollment_grade(PDO $pdo, int $classId, int $praktikanId): array
{
    $stmtClass = $pdo->prepare('SELECT weight_pretest, weight_practice, weight_report, weight_responsi FROM classes WHERE id = ?');
    $stmtClass->execute([$classId]);
    $cls = $stmtClass->fetch();
    if (!$cls) {
        return ['avg_pretest' => null, 'avg_practice' => null, 'avg_report' => null, 'final_score' => null, 'final_grade' => null];
    }

    $stmtAvg = $pdo->prepare(
        'SELECT
            AVG(s.pretest_score)  AS avg_pretest,
            AVG(s.practice_score) AS avg_practice,
            AVG(s.report_score)   AS avg_report,
            COUNT(s.id)           AS total_submissions
         FROM submissions s
         INNER JOIN modules m ON m.id = s.module_id
         WHERE m.class_id = ? AND s.praktikan_id = ?'
    );
    $stmtAvg->execute([$classId, $praktikanId]);
    $avg = $stmtAvg->fetch();

    // Integrasikan nilai rata-rata dari Tugas Classroom (assignment_submissions) jika ada
    $stmtAsgAvg = $pdo->prepare(
        'SELECT AVG(s.score) AS avg_asg_score
         FROM assignment_submissions s
         INNER JOIN assignments a ON a.id = s.assignment_id
         WHERE a.class_id = ? AND s.praktikan_id = ? AND s.score IS NOT NULL'
    );
    $stmtAsgAvg->execute([$classId, $praktikanId]);
    $avgAsgScore = $stmtAsgAvg->fetchColumn();
    if ($avg['avg_report'] === null && $avgAsgScore !== false && $avgAsgScore !== null) {
        $avg['avg_report'] = (float)$avgAsgScore;
    }

    $stmtEnroll = $pdo->prepare('SELECT id, responsi_score FROM enrollments WHERE class_id = ? AND praktikan_id = ?');
    $stmtEnroll->execute([$classId, $praktikanId]);
    $enroll = $stmtEnroll->fetch();
    if (!$enroll) {
        return ['avg_pretest' => null, 'avg_practice' => null, 'avg_report' => null, 'final_score' => null, 'final_grade' => null];
    }

    $pretest  = $avg['avg_pretest'] !== null ? (float)$avg['avg_pretest'] : 0.0;
    $practice = $avg['avg_practice'] !== null ? (float)$avg['avg_practice'] : 0.0;
    $report   = $avg['avg_report'] !== null ? (float)$avg['avg_report'] : 0.0;
    $responsi = $enroll['responsi_score'] !== null ? (float)$enroll['responsi_score'] : 0.0;

    $hasAnyScore = ($avg['avg_pretest'] !== null || $avg['avg_practice'] !== null || $avg['avg_report'] !== null || $enroll['responsi_score'] !== null);

    $finalScore = null;
    $finalGrade = null;

    if ($hasAnyScore) {
        $finalScore = round(
            ($pretest  * ((int)$cls['weight_pretest']  / 100)) +
            ($practice * ((int)$cls['weight_practice'] / 100)) +
            ($report   * ((int)$cls['weight_report']   / 100)) +
            ($responsi * ((int)$cls['weight_responsi'] / 100)),
            2
        );
        $finalGrade = score_to_letter($finalScore);
    }

    $upd = $pdo->prepare('UPDATE enrollments SET final_score = ?, final_grade = ? WHERE id = ?');
    $upd->execute([$finalScore, $finalGrade, $enroll['id']]);

    return [
        'avg_pretest'  => $avg['avg_pretest'] !== null ? round((float)$avg['avg_pretest'], 2) : null,
        'avg_practice' => $avg['avg_practice'] !== null ? round((float)$avg['avg_practice'], 2) : null,
        'avg_report'   => $avg['avg_report'] !== null ? round((float)$avg['avg_report'], 2) : null,
        'responsi'     => $enroll['responsi_score'] !== null ? round((float)$enroll['responsi_score'], 2) : null,
        'final_score'  => $finalScore,
        'final_grade'  => $finalGrade,
    ];
}

function recalculate_class_grades(PDO $pdo, int $classId): void
{
    $stmt = $pdo->prepare('SELECT praktikan_id FROM enrollments WHERE class_id = ?');
    $stmt->execute([$classId]);
    foreach ($stmt->fetchAll() as $row) {
        recalculate_enrollment_grade($pdo, $classId, (int)$row['praktikan_id']);
    }
}
