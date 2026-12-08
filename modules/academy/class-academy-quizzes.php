<?php
/**
 * Aura Academy Quizzes Manager
 * CRUD de quizzes, preguntas (8 tipos) y respuestas, más motor de intentos,
 * calificación automática y calificación manual docente.
 *
 * @package    Aura_Business_Suite
 * @subpackage Academy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Aura_Academy_Quizzes {

	const TABLE_QUIZZES   = 'aura_academy_quizzes';
	const TABLE_QUESTIONS = 'aura_academy_quiz_questions';
	const TABLE_ANSWERS   = 'aura_academy_quiz_answers';
	const TABLE_ATTEMPTS  = 'aura_academy_quiz_attempts';

	const QUESTION_TYPES = array(
		'true_false',
		'single_choice',
		'multiple_choice',
		'fill_blank',
		'matching',
		'ordering',
		'open_ended',
		'short_answer',
	);

	// ─────────────────────────────────────────────────────────────
	// QUIZZES: CRUD
	// ─────────────────────────────────────────────────────────────

	public static function create_quiz( int $lesson_id, int $course_id, array $data ) {
		global $wpdb;

		if ( $lesson_id <= 0 || $course_id <= 0 ) {
			return new WP_Error( 'invalid_args', __( 'Lección o curso inválido.', 'aura-suite' ) );
		}

		$title = sanitize_text_field( (string) ( $data['title'] ?? '' ) );
		if ( '' === trim( $title ) ) {
			$title = __( 'Evaluación', 'aura-suite' );
		}

		$now = current_time( 'mysql' );
		$res = $wpdb->insert(
			$wpdb->prefix . self::TABLE_QUIZZES,
			array(
				'lesson_id'            => $lesson_id,
				'course_id'            => $course_id,
				'title'                => $title,
				'description'          => sanitize_textarea_field( (string) ( $data['description'] ?? '' ) ) ?: null,
				'time_limit_min'       => max( 0, (int) ( $data['time_limit_min'] ?? 0 ) ),
				'attempts_allowed'     => max( 0, (int) ( $data['attempts_allowed'] ?? 0 ) ),
				'passing_grade'        => max( 0.0, min( 100.0, round( (float) ( $data['passing_grade'] ?? 70.0 ), 2 ) ) ),
				'randomize_questions'  => ! empty( $data['randomize_questions'] ) ? 1 : 0,
				'show_correct_answers' => isset( $data['show_correct_answers'] ) ? ( ! empty( $data['show_correct_answers'] ) ? 1 : 0 ) : 1,
				'settings_json'        => isset( $data['settings'] ) ? wp_json_encode( $data['settings'], JSON_UNESCAPED_UNICODE ) : null,
				'created_at'           => $now,
				'updated_at'           => $now,
			)
		);

		if ( false === $res ) {
			return new WP_Error( 'db_error', __( 'No se pudo crear el quiz.', 'aura-suite' ) );
		}

		$quiz_id = (int) $wpdb->insert_id;
		Aura_Academy_Audit::log( 'quiz_created', 'quiz', $quiz_id, array( 'lesson_id' => $lesson_id, 'course_id' => $course_id ) );

		return $quiz_id;
	}

	public static function update_quiz( int $quiz_id, array $data ) {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE_QUIZZES;

		$row = array();
		if ( array_key_exists( 'title', $data ) ) {
			$row['title'] = sanitize_text_field( (string) $data['title'] );
		}
		if ( array_key_exists( 'description', $data ) ) {
			$row['description'] = sanitize_textarea_field( (string) $data['description'] ) ?: null;
		}
		if ( array_key_exists( 'time_limit_min', $data ) ) {
			$row['time_limit_min'] = max( 0, (int) $data['time_limit_min'] );
		}
		if ( array_key_exists( 'attempts_allowed', $data ) ) {
			$row['attempts_allowed'] = max( 0, (int) $data['attempts_allowed'] );
		}
		if ( array_key_exists( 'passing_grade', $data ) ) {
			$row['passing_grade'] = max( 0.0, min( 100.0, round( (float) $data['passing_grade'], 2 ) ) );
		}
		if ( array_key_exists( 'randomize_questions', $data ) ) {
			$row['randomize_questions'] = ! empty( $data['randomize_questions'] ) ? 1 : 0;
		}
		if ( array_key_exists( 'show_correct_answers', $data ) ) {
			$row['show_correct_answers'] = ! empty( $data['show_correct_answers'] ) ? 1 : 0;
		}
		if ( array_key_exists( 'settings', $data ) ) {
			$row['settings_json'] = is_string( $data['settings'] ) ? $data['settings'] : wp_json_encode( $data['settings'], JSON_UNESCAPED_UNICODE );
		}

		$row['updated_at'] = current_time( 'mysql' );

		$res = $wpdb->update( $table, $row, array( 'id' => $quiz_id ) );
		return false !== $res ? true : new WP_Error( 'db_error', __( 'No se pudo actualizar el quiz.', 'aura-suite' ) );
	}

	public static function delete_quiz( int $quiz_id ): bool {
		global $wpdb;
		$q_ids = $wpdb->get_col( $wpdb->prepare(
			"SELECT id FROM `{$wpdb->prefix}" . self::TABLE_QUESTIONS . "` WHERE quiz_id = %d",
			$quiz_id
		) );
		foreach ( (array) $q_ids as $qid ) {
			$wpdb->delete( $wpdb->prefix . self::TABLE_ANSWERS, array( 'question_id' => (int) $qid ), array( '%d' ) );
		}
		$wpdb->delete( $wpdb->prefix . self::TABLE_QUESTIONS, array( 'quiz_id' => $quiz_id ), array( '%d' ) );
		$wpdb->delete( $wpdb->prefix . self::TABLE_QUIZZES, array( 'id' => $quiz_id ), array( '%d' ) );
		return true;
	}

	public static function get_quiz( int $quiz_id, bool $with_questions = true, bool $hide_correct = false ) {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE_QUIZZES;
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE id = %d", $quiz_id ) );
		if ( ! $row ) {
			return null;
		}
		return self::hydrate_quiz( $row, $with_questions, $hide_correct );
	}

	public static function get_quiz_by_lesson( int $lesson_id, bool $with_questions = true, bool $hide_correct = false ) {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE_QUIZZES;
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE lesson_id = %d LIMIT 1", $lesson_id ) );
		if ( ! $row ) {
			return null;
		}
		return self::hydrate_quiz( $row, $with_questions, $hide_correct );
	}

	// ─────────────────────────────────────────────────────────────
	// PREGUNTAS Y RESPUESTAS
	// ─────────────────────────────────────────────────────────────

	/**
	 * Crea o actualiza una pregunta y sincroniza sus opciones de respuesta.
	 *
	 * @param  int   $quiz_id ID del quiz.
	 * @param  array $data    Claves: id (opcional), question_type, question_title, question_description, points, is_required, sort_order, answers[].
	 * @return int|WP_Error ID de la pregunta.
	 */
	public static function save_question( int $quiz_id, array $data ) {
		global $wpdb;

		if ( $quiz_id <= 0 ) {
			return new WP_Error( 'invalid_quiz', __( 'Quiz inválido.', 'aura-suite' ) );
		}

		$q_type = in_array( $data['question_type'] ?? 'single_choice', self::QUESTION_TYPES, true )
			? $data['question_type']
			: 'single_choice';

		$title = wp_kses_post( (string) ( $data['question_title'] ?? '' ) );
		if ( '' === trim( wp_strip_all_tags( $title ) ) ) {
			return new WP_Error( 'missing_question', __( 'El enunciado de la pregunta es obligatorio.', 'aura-suite' ) );
		}

		$t_questions = $wpdb->prefix . self::TABLE_QUESTIONS;
		$t_answers   = $wpdb->prefix . self::TABLE_ANSWERS;
		$question_id = absint( $data['id'] ?? 0 );

		$payload = array(
			'quiz_id'              => $quiz_id,
			'question_type'        => $q_type,
			'question_title'       => $title,
			'question_description' => wp_kses_post( (string) ( $data['question_description'] ?? '' ) ) ?: null,
			'points'               => max( 0.0, round( (float) ( $data['points'] ?? 1.0 ), 2 ) ),
			'is_required'          => isset( $data['is_required'] ) ? ( ! empty( $data['is_required'] ) ? 1 : 0 ) : 1,
			'sort_order'           => isset( $data['sort_order'] )
				? (int) $data['sort_order']
				: (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(MAX(sort_order), 0) + 1 FROM `{$t_questions}` WHERE quiz_id = %d", $quiz_id ) ),
			'settings_json'        => isset( $data['settings'] ) ? wp_json_encode( $data['settings'], JSON_UNESCAPED_UNICODE ) : null,
		);

		if ( $question_id > 0 ) {
			$wpdb->update( $t_questions, $payload, array( 'id' => $question_id, 'quiz_id' => $quiz_id ) );
		} else {
			$res = $wpdb->insert( $t_questions, $payload );
			if ( false === $res ) {
				return new WP_Error( 'db_error', __( 'No se pudo guardar la pregunta.', 'aura-suite' ) );
			}
			$question_id = (int) $wpdb->insert_id;
		}

		if ( array_key_exists( 'answers', $data ) && is_array( $data['answers'] ) ) {
			$wpdb->delete( $t_answers, array( 'question_id' => $question_id ), array( '%d' ) );
			$order = 1;
			foreach ( $data['answers'] as $ans ) {
				if ( ! is_array( $ans ) ) {
					continue;
				}
				$ans_title = sanitize_text_field( (string) ( $ans['answer_title'] ?? '' ) );
				if ( '' === $ans_title && '' === (string) ( $ans['answer_match'] ?? '' ) ) {
					continue;
				}
				$wpdb->insert(
					$t_answers,
					array(
						'question_id'  => $question_id,
						'answer_title' => $ans_title,
						'answer_match' => isset( $ans['answer_match'] ) ? sanitize_text_field( (string) $ans['answer_match'] ) : null,
						'is_correct'   => ! empty( $ans['is_correct'] ) ? 1 : 0,
						'sort_order'   => isset( $ans['sort_order'] ) ? (int) $ans['sort_order'] : $order++,
					)
				);
			}
		}

		return $question_id;
	}

	public static function delete_question( int $question_id ): bool {
		global $wpdb;
		$wpdb->delete( $wpdb->prefix . self::TABLE_ANSWERS, array( 'question_id' => $question_id ), array( '%d' ) );
		return false !== $wpdb->delete( $wpdb->prefix . self::TABLE_QUESTIONS, array( 'id' => $question_id ), array( '%d' ) );
	}

	public static function get_questions( int $quiz_id, bool $hide_correct = false ): array {
		global $wpdb;

		$t_questions = $wpdb->prefix . self::TABLE_QUESTIONS;
		$t_answers   = $wpdb->prefix . self::TABLE_ANSWERS;

		$questions = $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM `{$t_questions}` WHERE quiz_id = %d ORDER BY sort_order ASC, id ASC",
			$quiz_id
		) ) ?: array();

		if ( empty( $questions ) ) {
			return array();
		}

		$q_ids        = array_map( fn( $q ) => (int) $q->id, $questions );
		$placeholders = implode( ',', array_fill( 0, count( $q_ids ), '%d' ) );
		$answers      = $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM `{$t_answers}` WHERE question_id IN ({$placeholders}) ORDER BY sort_order ASC, id ASC",
			...$q_ids
		) ) ?: array();

		$ans_map = array();
		foreach ( $answers as $a ) {
			$a->id          = (int) $a->id;
			$a->question_id = (int) $a->question_id;
			$a->sort_order  = (int) $a->sort_order;
			$a->is_correct  = $hide_correct ? null : (bool) $a->is_correct;
			if ( $hide_correct ) {
				unset( $a->is_correct );
			}
			$ans_map[ $a->question_id ][] = $a;
		}

		foreach ( $questions as $q ) {
			$q->id          = (int) $q->id;
			$q->quiz_id     = (int) $q->quiz_id;
			$q->points      = (float) $q->points;
			$q->is_required = (bool) $q->is_required;
			$q->sort_order  = (int) $q->sort_order;
			$q->settings    = ! empty( $q->settings_json ) ? ( json_decode( $q->settings_json, true ) ?: array() ) : array();
			$q->answers     = $ans_map[ $q->id ] ?? array();
		}

		return $questions;
	}

	// ─────────────────────────────────────────────────────────────
	// INTENTOS Y MOTOR DE CALIFICACIÓN
	// ─────────────────────────────────────────────────────────────

	/**
	 * Inicia un nuevo intento de quiz para una matrícula.
	 *
	 * @return object|WP_Error
	 */
	public static function start_attempt( int $quiz_id, int $enrollment_id, ?int $user_id = null ) {
		global $wpdb;

		$quiz = self::get_quiz( $quiz_id, true, true );
		if ( ! $quiz ) {
			return new WP_Error( 'quiz_not_found', __( 'Quiz no encontrado.', 'aura-suite' ) );
		}
		if ( empty( $quiz->questions ) ) {
			return new WP_Error( 'empty_quiz', __( 'Este cuestionario aún no tiene preguntas configuradas.', 'aura-suite' ) );
		}

		$enrollment = Aura_Academy_Enrollments::get( $enrollment_id );
		if ( ! $enrollment ) {
			return new WP_Error( 'enrollment_not_found', __( 'Matrícula no encontrada.', 'aura-suite' ) );
		}

		$uid = $user_id ?: (int) $enrollment->user_id;
		if ( (int) $enrollment->user_id !== $uid ) {
			return new WP_Error( 'forbidden', __( 'La matrícula no corresponde al usuario.', 'aura-suite' ) );
		}
		if ( ! in_array( $enrollment->status, array( 'active', 'completed' ), true ) ) {
			return new WP_Error( 'inactive_enrollment', __( 'La matrícula no está activa.', 'aura-suite' ) );
		}

		$t_attempts  = $wpdb->prefix . self::TABLE_ATTEMPTS;
		$in_progress = $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM `{$t_attempts}` WHERE quiz_id = %d AND enrollment_id = %d AND status = 'in_progress' ORDER BY id DESC LIMIT 1",
			$quiz_id,
			$enrollment_id
		) );

		if ( $in_progress ) {
			$remaining_sec = null;
			$expired       = false;
			if ( $quiz->time_limit_min > 0 ) {
				$started_ts    = strtotime( (string) $in_progress->started_at );
				$elapsed_sec   = max( 0, current_time( 'timestamp' ) - $started_ts );
				$remaining_sec = max( 0, ( $quiz->time_limit_min * 60 ) - $elapsed_sec );
				if ( $remaining_sec <= 0 ) {
					self::submit_attempt( (int) $in_progress->id, array(), $uid );
					$expired = true;
				}
			}

			if ( ! $expired ) {
				$attempt = self::get_attempt( (int) $in_progress->id );
				if ( $quiz->randomize_questions && ! empty( $quiz->questions ) ) {
					shuffle( $quiz->questions );
				}
				$attempt->quiz              = $quiz;
				$attempt->remaining_seconds = $remaining_sec;
				return $attempt;
			}
		}

		if ( $quiz->attempts_allowed > 0 ) {
			$count = (int) $wpdb->get_var( $wpdb->prepare(
				"SELECT COUNT(*) FROM `{$t_attempts}` WHERE quiz_id = %d AND enrollment_id = %d AND status != 'in_progress'",
				$quiz_id,
				$enrollment_id
			) );
			if ( $count >= $quiz->attempts_allowed ) {
				return new WP_Error( 'max_attempts', __( 'Has alcanzado el máximo de intentos permitidos para este quiz.', 'aura-suite' ) );
			}
		}

		$total_marks = 0.0;
		foreach ( $quiz->questions as $q ) {
			$total_marks += (float) $q->points;
		}

		$res = $wpdb->insert(
			$t_attempts,
			array(
				'quiz_id'       => $quiz_id,
				'enrollment_id' => $enrollment_id,
				'user_id'       => $uid,
				'total_marks'   => round( $total_marks, 2 ),
				'earned_marks'  => 0.00,
				'percentage'    => 0.00,
				'is_passed'     => 0,
				'status'        => 'in_progress',
				'started_at'    => current_time( 'mysql' ),
			)
		);

		if ( false === $res ) {
			return new WP_Error( 'db_error', __( 'No se pudo iniciar el intento.', 'aura-suite' ) );
		}

		$attempt = self::get_attempt( (int) $wpdb->insert_id );
		if ( $quiz->randomize_questions && ! empty( $quiz->questions ) ) {
			shuffle( $quiz->questions );
		}
		$attempt->quiz              = $quiz;
		$attempt->remaining_seconds = $quiz->time_limit_min > 0 ? ( $quiz->time_limit_min * 60 ) : null;

		return $attempt;
	}

	/**
	 * Envía las respuestas de un intento y ejecuta calificación automática (y marca pending_review si hay preguntas abiertas).
	 *
	 * @param  int   $attempt_id        ID del intento.
	 * @param  array $submitted_answers Mapa [question_id => respuesta] o lista de ['question_id' => ..., 'answer' => ...].
	 * @return object|WP_Error
	 */
	public static function submit_attempt( int $attempt_id, array $submitted_answers, ?int $user_id = null ) {
		global $wpdb;

		$attempt = self::get_attempt( $attempt_id );
		if ( ! $attempt ) {
			return new WP_Error( 'attempt_not_found', __( 'Intento no encontrado.', 'aura-suite' ) );
		}
		if ( $user_id && (int) $attempt->user_id !== $user_id ) {
			return new WP_Error( 'forbidden', __( 'Este intento pertenece a otro usuario.', 'aura-suite' ) );
		}
		if ( 'in_progress' !== $attempt->status ) {
			return new WP_Error( 'already_submitted', __( 'Este intento ya fue enviado.', 'aura-suite' ) );
		}

		$quiz = self::get_quiz( (int) $attempt->quiz_id, true, false );
		if ( ! $quiz ) {
			return new WP_Error( 'quiz_not_found', __( 'Quiz no encontrado.', 'aura-suite' ) );
		}

		// Normalizar respuestas a mapa [question_id => answer].
		$normalized = array();
		foreach ( $submitted_answers as $k => $v ) {
			if ( is_array( $v ) && isset( $v['question_id'] ) ) {
				$normalized[ (int) $v['question_id'] ] = $v['answer'] ?? null;
			} else {
				$normalized[ (int) $k ] = $v;
			}
		}

		$total_marks    = 0.0;
		$earned_marks   = 0.0;
		$needs_manual   = false;
		$detail_records = array();

		foreach ( $quiz->questions as $question ) {
			$qid    = (int) $question->id;
			$points = (float) $question->points;
			$total_marks += $points;

			$given   = $normalized[ $qid ] ?? null;
			$eval    = self::evaluate_question( $question, $given );

			if ( $eval['needs_manual'] ) {
				$needs_manual = true;
			}
			$earned_marks += $eval['earned'];

			$detail_records[ $qid ] = array(
				'question_id'   => $qid,
				'question_type' => $question->question_type,
				'given_answer'  => $given,
				'max_points'    => $points,
				'earned_points' => $eval['earned'],
				'is_correct'    => $eval['is_correct'],
				'needs_manual'  => $eval['needs_manual'],
			);
		}

		$percentage = $total_marks > 0 ? round( ( $earned_marks / $total_marks ) * 100, 2 ) : 100.0;
		$status     = $needs_manual ? 'pending_review' : 'graded';
		$is_passed  = ( ! $needs_manual && $percentage >= (float) $quiz->passing_grade ) ? 1 : 0;
		$now        = current_time( 'mysql' );

		$wpdb->update(
			$wpdb->prefix . self::TABLE_ATTEMPTS,
			array(
				'total_marks'  => round( $total_marks, 2 ),
				'earned_marks' => round( $earned_marks, 2 ),
				'percentage'   => $percentage,
				'is_passed'    => $is_passed,
				'answers_json' => wp_json_encode( $detail_records, JSON_UNESCAPED_UNICODE ),
				'status'       => $status,
				'finished_at'  => $now,
			),
			array( 'id' => $attempt_id )
		);

		if ( 'graded' === $status && 1 === $is_passed && class_exists( 'Aura_Academy_Progress' ) ) {
			Aura_Academy_Progress::mark_lesson_completed( (int) $attempt->enrollment_id, (int) $quiz->lesson_id, (int) $attempt->user_id );
		}

		Aura_Academy_Audit::log( 'quiz_submitted', 'quiz_attempt', $attempt_id, array(
			'quiz_id'    => (int) $quiz->id,
			'percentage' => $percentage,
			'status'     => $status,
			'is_passed'  => (bool) $is_passed,
		) );

		do_action( 'aura_academy_quiz_submitted', $attempt_id, $quiz, $attempt->user_id );

		return self::get_attempt( $attempt_id );
	}

	/**
	 * Calificación manual de preguntas abiertas / revisión docente de un intento.
	 *
	 * @param  int    $attempt_id    ID del intento.
	 * @param  array  $manual_scores Mapa [question_id => puntos_otorgados].
	 * @param  string $feedback      Retroalimentación opcional.
	 * @return object|WP_Error
	 */
	public static function grade_attempt( int $attempt_id, array $manual_scores, string $feedback = '', ?int $grader_id = null ) {
		global $wpdb;

		$attempt = self::get_attempt( $attempt_id );
		if ( ! $attempt ) {
			return new WP_Error( 'attempt_not_found', __( 'Intento no encontrado.', 'aura-suite' ) );
		}
		if ( 'in_progress' === $attempt->status ) {
			return new WP_Error( 'attempt_in_progress', __( 'El intento aún está en progreso y no ha sido enviado.', 'aura-suite' ) );
		}

		$quiz = self::get_quiz( (int) $attempt->quiz_id, false );
		if ( ! $quiz ) {
			return new WP_Error( 'quiz_not_found', __( 'Quiz no encontrado.', 'aura-suite' ) );
		}

		$details = is_array( $attempt->answers ) ? $attempt->answers : array();
		$total   = 0.0;
		$earned  = 0.0;

		foreach ( $details as $qid => $item ) {
			$max_pts = (float) ( $item['max_points'] ?? 0 );
			$total  += $max_pts;
			if ( array_key_exists( $qid, $manual_scores ) || array_key_exists( (string) $qid, $manual_scores ) ) {
				$score = max( 0.0, min( $max_pts, round( (float) ( $manual_scores[ $qid ] ?? $manual_scores[ (string) $qid ] ), 2 ) ) );
				$details[ $qid ]['earned_points'] = $score;
				$details[ $qid ]['is_correct']    = ( $max_pts > 0 && $score >= $max_pts );
				$details[ $qid ]['needs_manual']  = false;
			}
			$earned += (float) $details[ $qid ]['earned_points'];
		}

		$percentage = $total > 0 ? round( ( $earned / $total ) * 100, 2 ) : 100.0;
		$is_passed  = ( $percentage >= (float) $quiz->passing_grade ) ? 1 : 0;
		$grader     = $grader_id ?: ( get_current_user_id() ?: null );

		$wpdb->update(
			$wpdb->prefix . self::TABLE_ATTEMPTS,
			array(
				'total_marks'  => round( $total, 2 ),
				'earned_marks' => round( $earned, 2 ),
				'percentage'   => $percentage,
				'is_passed'    => $is_passed,
				'answers_json' => wp_json_encode( $details, JSON_UNESCAPED_UNICODE ),
				'status'       => 'graded',
				'graded_by'    => $grader,
				'feedback'     => sanitize_textarea_field( $feedback ) ?: null,
				'finished_at'  => $attempt->finished_at ?: current_time( 'mysql' ),
			),
			array( 'id' => $attempt_id )
		);

		if ( 1 === $is_passed && class_exists( 'Aura_Academy_Progress' ) ) {
			Aura_Academy_Progress::mark_lesson_completed( (int) $attempt->enrollment_id, (int) $quiz->lesson_id, (int) $attempt->user_id );
		}

		$updated = self::get_attempt( $attempt_id );
		Aura_Academy_Audit::log( 'quiz_graded', 'quiz_attempt', $attempt_id, array(
			'quiz_id'    => (int) $quiz->id,
			'percentage' => $percentage,
			'is_passed'  => (bool) $is_passed,
			'graded_by'  => $grader,
		) );

		do_action( 'aura_academy_quiz_graded', $attempt_id, $updated );

		return $updated;
	}

	public static function get_attempt( int $attempt_id ) {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE_ATTEMPTS;
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE id = %d", $attempt_id ) );
		return $row ? self::hydrate_attempt( $row ) : null;
	}

	public static function get_attempts( array $filters = array() ): array {
		global $wpdb;
		$table     = $wpdb->prefix . self::TABLE_ATTEMPTS;
		$t_quizzes = $wpdb->prefix . self::TABLE_QUIZZES;
		$t_courses = $wpdb->prefix . 'aura_academy_courses';

		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $filters['quiz_id'] ) ) {
			$where[]  = 'a.quiz_id = %d';
			$params[] = absint( $filters['quiz_id'] );
		}
		if ( ! empty( $filters['enrollment_id'] ) ) {
			$where[]  = 'a.enrollment_id = %d';
			$params[] = absint( $filters['enrollment_id'] );
		}
		if ( ! empty( $filters['user_id'] ) ) {
			$where[]  = 'a.user_id = %d';
			$params[] = absint( $filters['user_id'] );
		}
		if ( ! empty( $filters['course_id'] ) ) {
			$where[]  = 'q.course_id = %d';
			$params[] = absint( $filters['course_id'] );
		}
		if ( ! empty( $filters['status'] ) ) {
			$where[]  = 'a.status = %s';
			$params[] = sanitize_key( (string) $filters['status'] );
		}

		$where_sql = 'WHERE ' . implode( ' AND ', $where );
		$limit     = min( 100, max( 1, (int) ( $filters['limit'] ?? 50 ) ) );

		$sql = "SELECT a.*, q.title AS quiz_title, q.course_id, q.lesson_id, c.title AS course_title,
					   u.display_name AS user_name, u.user_email
				FROM `{$table}` a
				INNER JOIN `{$t_quizzes}` q ON q.id = a.quiz_id
				INNER JOIN `{$t_courses}` c ON c.id = q.course_id
				LEFT JOIN `{$wpdb->users}` u ON u.ID = a.user_id
				{$where_sql}
				ORDER BY a.id DESC
				LIMIT %d";
		$params[] = $limit;

		$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$params ) ) ?: array();
		foreach ( $rows as $row ) {
			self::hydrate_attempt( $row );
		}
		return $rows;
	}

	// ─────────────────────────────────────────────────────────────
	// MOTOR DE EVALUACIÓN POR TIPO DE PREGUNTA
	// ─────────────────────────────────────────────────────────────

	/**
	 * Evalúa una pregunta según su tipo.
	 *
	 * @return array{earned:float, is_correct:bool, needs_manual:bool}
	 */
	private static function evaluate_question( object $question, $given ): array {
		$points  = (float) $question->points;
		$answers = is_array( $question->answers ) ? $question->answers : array();

		switch ( $question->question_type ) {
			case 'true_false':
			case 'single_choice':
				$selected_id = (int) $given;
				foreach ( $answers as $a ) {
					if ( (int) $a->id === $selected_id && $a->is_correct ) {
						return array( 'earned' => $points, 'is_correct' => true, 'needs_manual' => false );
					}
				}
				return array( 'earned' => 0.0, 'is_correct' => false, 'needs_manual' => false );

			case 'multiple_choice':
				$selected = array_unique( array_map( 'intval', is_array( $given ) ? $given : array() ) );
				sort( $selected );
				$correct = array();
				foreach ( $answers as $a ) {
					if ( $a->is_correct ) {
						$correct[] = (int) $a->id;
					}
				}
				sort( $correct );
				$ok = ( ! empty( $correct ) && $selected === $correct );
				return array( 'earned' => $ok ? $points : 0.0, 'is_correct' => $ok, 'needs_manual' => false );

			case 'fill_blank':
				$text     = self::to_lower( trim( sanitize_text_field( (string) $given ) ) );
				$has_flag = false;
				foreach ( $answers as $a ) {
					if ( $a->is_correct ) {
						$has_flag = true;
						break;
					}
				}
				$accepted = array();
				foreach ( $answers as $a ) {
					if ( $a->is_correct || ! $has_flag ) {
						foreach ( explode( '|', (string) $a->answer_title ) as $variant ) {
							$v = self::to_lower( trim( $variant ) );
							if ( '' !== $v ) {
								$accepted[] = $v;
							}
						}
					}
				}
				$ok = ( '' !== $text && in_array( $text, $accepted, true ) );
				return array( 'earned' => $ok ? $points : 0.0, 'is_correct' => $ok, 'needs_manual' => false );

			case 'matching':
				if ( ! is_array( $given ) || empty( $answers ) ) {
					return array( 'earned' => 0.0, 'is_correct' => false, 'needs_manual' => false );
				}
				$total_pairs   = count( $answers );
				$matched_pairs = 0;
				foreach ( $answers as $a ) {
					$expected = self::to_lower( trim( (string) $a->answer_match ) );
					$actual   = self::to_lower( trim( sanitize_text_field( (string) ( $given[ $a->id ] ?? $given[ (string) $a->id ] ?? '' ) ) ) );
					if ( '' !== $expected && $actual === $expected ) {
						$matched_pairs++;
					}
				}
				$earned = $total_pairs > 0 ? round( $points * ( $matched_pairs / $total_pairs ), 2 ) : 0.0;
				return array(
					'earned'       => $earned,
					'is_correct'   => ( $matched_pairs === $total_pairs ),
					'needs_manual' => false,
				);

			case 'ordering':
				$submitted_order = array_map( 'intval', is_array( $given ) ? array_values( $given ) : array() );
				$expected_order  = array_map( fn( $a ) => (int) $a->id, $answers );
				$ok              = ( ! empty( $expected_order ) && $submitted_order === $expected_order );
				return array( 'earned' => $ok ? $points : 0.0, 'is_correct' => $ok, 'needs_manual' => false );

			case 'short_answer':
				$expected = array();
				foreach ( $answers as $a ) {
					if ( $a->is_correct && '' !== trim( (string) $a->answer_title ) ) {
						$expected[] = self::to_lower( trim( (string) $a->answer_title ) );
					}
				}
				if ( empty( $expected ) ) {
					return array( 'earned' => 0.0, 'is_correct' => false, 'needs_manual' => true );
				}
				$text = self::to_lower( trim( sanitize_text_field( (string) $given ) ) );
				$ok   = in_array( $text, $expected, true );
				return array( 'earned' => $ok ? $points : 0.0, 'is_correct' => $ok, 'needs_manual' => false );

			case 'open_ended':
			default:
				return array( 'earned' => 0.0, 'is_correct' => false, 'needs_manual' => true );
		}
	}

	private static function hydrate_quiz( object $row, bool $with_questions, bool $hide_correct ): object {
		$row->id                   = (int) $row->id;
		$row->lesson_id            = (int) $row->lesson_id;
		$row->course_id            = (int) $row->course_id;
		$row->time_limit_min       = (int) $row->time_limit_min;
		$row->attempts_allowed     = (int) $row->attempts_allowed;
		$row->passing_grade        = (float) $row->passing_grade;
		$row->randomize_questions  = (bool) $row->randomize_questions;
		$row->show_correct_answers = (bool) $row->show_correct_answers;
		$row->settings             = ! empty( $row->settings_json ) ? ( json_decode( $row->settings_json, true ) ?: array() ) : array();
		if ( $with_questions ) {
			$row->questions = self::get_questions( $row->id, $hide_correct );
		}
		return $row;
	}

	private static function hydrate_attempt( object $row ): object {
		$row->id            = (int) $row->id;
		$row->quiz_id       = (int) $row->quiz_id;
		$row->enrollment_id = (int) $row->enrollment_id;
		$row->user_id       = (int) $row->user_id;
		$row->total_marks   = (float) $row->total_marks;
		$row->earned_marks  = (float) $row->earned_marks;
		$row->percentage    = (float) $row->percentage;
		$row->is_passed     = (bool) $row->is_passed;
		$row->graded_by     = $row->graded_by ? (int) $row->graded_by : null;
		$row->answers       = ! empty( $row->answers_json ) ? ( json_decode( $row->answers_json, true ) ?: array() ) : array();
		return $row;
	}

	private static function to_lower( string $text ): string {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
	}
}
