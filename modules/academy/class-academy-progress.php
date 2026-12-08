<?php
/**
 * Aura Academy Progress Manager
 * Progreso por lección/vídeo, cálculo de porcentaje, cierre strict vs flexible,
 * autocompletado al 100%, reseteo de progreso y evento aura_academy_course_completed.
 *
 * @package    Aura_Business_Suite
 * @subpackage Academy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Aura_Academy_Progress {

	const TABLE = 'aura_academy_progress';

	/**
	 * Marca una lección como completada para una matrícula, recalcula el %
	 * y evalúa autocompletado del curso.
	 *
	 * @return array|WP_Error
	 */
	public static function mark_lesson_completed( int $enrollment_id, int $lesson_id, ?int $user_id = null ) {
		global $wpdb;

		$enrollment = Aura_Academy_Enrollments::get( $enrollment_id );
		if ( ! $enrollment ) {
			return new WP_Error( 'enrollment_not_found', __( 'Matrícula no encontrada.', 'aura-suite' ) );
		}
		if ( $user_id && (int) $enrollment->user_id !== $user_id ) {
			return new WP_Error( 'forbidden', __( 'La matrícula no pertenece a este usuario.', 'aura-suite' ) );
		}
		if ( ! in_array( $enrollment->status, array( 'active', 'completed' ), true ) ) {
			return new WP_Error( 'inactive_enrollment', __( 'La matrícula no está activa.', 'aura-suite' ) );
		}

		$lesson = Aura_Academy_Courses::get_lesson( $lesson_id );
		if ( ! $lesson || (int) $lesson->course_id !== (int) $enrollment->course_id ) {
			return new WP_Error( 'lesson_not_found', __( 'Lección no pertenece a este curso.', 'aura-suite' ) );
		}

		$table  = $wpdb->prefix . self::TABLE;
		$now    = current_time( 'mysql' );
		$exists = $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM `{$table}` WHERE enrollment_id = %d AND lesson_id = %d",
			$enrollment_id,
			$lesson_id
		) );

		if ( $exists ) {
			$wpdb->update(
				$table,
				array(
					'status'       => 'completed',
					'completed_at' => $exists->completed_at ?: $now,
				),
				array( 'enrollment_id' => $enrollment_id, 'lesson_id' => $lesson_id )
			);
		} else {
			$wpdb->insert(
				$table,
				array(
					'enrollment_id'     => $enrollment_id,
					'lesson_id'         => $lesson_id,
					'user_id'           => (int) $enrollment->user_id,
					'status'            => 'completed',
					'watch_seconds'     => (int) $lesson->duration_sec,
					'last_position_sec' => (int) $lesson->duration_sec,
					'completed_at'      => $now,
				)
			);
		}

		$pct    = self::recalculate_progress( $enrollment_id );
		$course = Aura_Academy_Courses::get( (int) $enrollment->course_id, false );

		$course_completed = ( 'completed' === $enrollment->status );
		if ( ! $course_completed && $course && $course->autocomplete && $pct >= 100.0 ) {
			$done = self::complete_course( $enrollment_id, false );
			if ( true === $done ) {
				$course_completed = true;
			}
		}

		$fresh = Aura_Academy_Enrollments::get( $enrollment_id );

		return array(
			'enrollment_id'    => $enrollment_id,
			'lesson_id'        => $lesson_id,
			'lesson_completed' => true,
			'progress_pct'     => $fresh ? $fresh->progress_pct : $pct,
			'course_completed' => $course_completed || ( $fresh && 'completed' === $fresh->status ),
			'certificate_id'   => $fresh ? $fresh->certificate_id : null,
		);
	}

	/**
	 * Actualiza el progreso de reproducción de vídeo y auto-completa si alcanza >= 90% de duración.
	 *
	 * @return array|WP_Error
	 */
	public static function update_video_progress(
		int  $enrollment_id,
		int  $lesson_id,
		int  $watch_seconds,
		int  $last_position_sec,
		?int $user_id = null
	) {
		global $wpdb;

		$enrollment = Aura_Academy_Enrollments::get( $enrollment_id );
		if ( ! $enrollment ) {
			return new WP_Error( 'enrollment_not_found', __( 'Matrícula no encontrada.', 'aura-suite' ) );
		}
		if ( $user_id && (int) $enrollment->user_id !== $user_id ) {
			return new WP_Error( 'forbidden', __( 'La matrícula no pertenece a este usuario.', 'aura-suite' ) );
		}
		if ( ! in_array( $enrollment->status, array( 'active', 'completed' ), true ) ) {
			return new WP_Error( 'inactive_enrollment', __( 'La matrícula no está activa.', 'aura-suite' ) );
		}

		$lesson = Aura_Academy_Courses::get_lesson( $lesson_id );
		if ( ! $lesson || (int) $lesson->course_id !== (int) $enrollment->course_id ) {
			return new WP_Error( 'lesson_not_found', __( 'Lección inválida.', 'aura-suite' ) );
		}
		if ( in_array( $lesson->item_type, array( 'quiz', 'assignment' ), true ) ) {
			return new WP_Error( 'invalid_item_type', __( 'Las evaluaciones y tareas no usan progreso de vídeo.', 'aura-suite' ) );
		}

		$watch_seconds     = max( 0, $watch_seconds );
		$last_position_sec = max( 0, $last_position_sec );

		$table  = $wpdb->prefix . self::TABLE;
		$exists = $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM `{$table}` WHERE enrollment_id = %d AND lesson_id = %d",
			$enrollment_id,
			$lesson_id
		) );

		if ( $exists ) {
			$wpdb->update(
				$table,
				array(
					'watch_seconds'     => max( (int) $exists->watch_seconds, $watch_seconds ),
					'last_position_sec' => $last_position_sec,
				),
				array( 'enrollment_id' => $enrollment_id, 'lesson_id' => $lesson_id )
			);
		} else {
			$wpdb->insert(
				$table,
				array(
					'enrollment_id'     => $enrollment_id,
					'lesson_id'         => $lesson_id,
					'user_id'           => (int) $enrollment->user_id,
					'status'            => 'in_progress',
					'watch_seconds'     => $watch_seconds,
					'last_position_sec' => $last_position_sec,
				)
			);
		}

		$auto_threshold = (int) get_option( 'aura_academy_video_complete_pct', 90 );
		if ( $lesson->duration_sec > 0 && $auto_threshold > 0 ) {
			$ratio = ( $watch_seconds / $lesson->duration_sec ) * 100;
			if ( $ratio >= $auto_threshold ) {
				return self::mark_lesson_completed( $enrollment_id, $lesson_id, $user_id );
			}
		}

		return array(
			'enrollment_id'     => $enrollment_id,
			'lesson_id'         => $lesson_id,
			'lesson_completed'  => (bool) ( $exists && 'completed' === $exists->status ),
			'watch_seconds'     => $watch_seconds,
			'last_position_sec' => $last_position_sec,
			'progress_pct'      => $enrollment->progress_pct,
			'course_completed'  => ( 'completed' === $enrollment->status ),
		);
	}

	/**
	 * Recalcula y persiste el porcentaje de progreso en wp_aura_academy_enrollments.
	 */
	public static function recalculate_progress( int $enrollment_id ): float {
		global $wpdb;

		$t_enroll  = $wpdb->prefix . 'aura_academy_enrollments';
		$t_lessons = $wpdb->prefix . 'aura_academy_lessons';
		$t_prog    = $wpdb->prefix . self::TABLE;

		$enrollment = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$t_enroll}` WHERE id = %d", $enrollment_id ) );
		if ( ! $enrollment ) {
			return 0.0;
		}

		$total_lessons = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM `{$t_lessons}` WHERE course_id = %d AND status = 'published'",
			(int) $enrollment->course_id
		) );

		if ( 0 === $total_lessons ) {
			$pct = 0.0;
		} else {
			$completed = (int) $wpdb->get_var( $wpdb->prepare(
				"SELECT COUNT(DISTINCT p.lesson_id)
				 FROM `{$t_prog}` p
				 INNER JOIN `{$t_lessons}` l ON l.id = p.lesson_id
				 WHERE p.enrollment_id = %d AND p.status = 'completed' AND l.course_id = %d AND l.status = 'published'",
				$enrollment_id,
				(int) $enrollment->course_id
			) );
			$pct = min( 100.0, round( ( $completed / $total_lessons ) * 100, 2 ) );
		}

		$wpdb->update(
			$t_enroll,
			array( 'progress_pct' => $pct ),
			array( 'id' => $enrollment_id )
		);

		return $pct;
	}

	/**
	 * Evalúa requisitos de cierre en modo strict (todas las lecciones, quizzes aprobados y tareas aprobadas).
	 *
	 * @return array{met:bool, pending_lessons:int, pending_quizzes:int, pending_assignments:int}
	 */
	public static function check_strict_requirements( int $enrollment_id ): array {
		global $wpdb;

		$enrollment = Aura_Academy_Enrollments::get( $enrollment_id );
		if ( ! $enrollment ) {
			return array( 'met' => false, 'pending_lessons' => 1, 'pending_quizzes' => 0, 'pending_assignments' => 0 );
		}

		$course_id = (int) $enrollment->course_id;
		$t_lessons = $wpdb->prefix . 'aura_academy_lessons';
		$t_prog    = $wpdb->prefix . self::TABLE;
		$t_quizzes = $wpdb->prefix . 'aura_academy_quizzes';
		$t_att     = $wpdb->prefix . 'aura_academy_quiz_attempts';
		$t_sub     = $wpdb->prefix . 'aura_academy_submissions';

		$lessons = $wpdb->get_results( $wpdb->prepare(
			"SELECT id, item_type FROM `{$t_lessons}` WHERE course_id = %d AND status = 'published'",
			$course_id
		) ) ?: array();

		$completed_ids = $wpdb->get_col( $wpdb->prepare(
			"SELECT lesson_id FROM `{$t_prog}` WHERE enrollment_id = %d AND status = 'completed'",
			$enrollment_id
		) );
		$completed_map = array_flip( array_map( 'intval', (array) $completed_ids ) );

		$pending_lessons     = 0;
		$pending_quizzes     = 0;
		$pending_assignments = 0;

		foreach ( $lessons as $lesson ) {
			$lid = (int) $lesson->id;
			if ( ! isset( $completed_map[ $lid ] ) ) {
				$pending_lessons++;
			}

			if ( 'quiz' === $lesson->item_type ) {
				$quiz_id = (int) $wpdb->get_var( $wpdb->prepare(
					"SELECT id FROM `{$t_quizzes}` WHERE lesson_id = %d LIMIT 1",
					$lid
				) );
				if ( $quiz_id > 0 ) {
					$passed = (int) $wpdb->get_var( $wpdb->prepare(
						"SELECT COUNT(*) FROM `{$t_att}` WHERE quiz_id = %d AND enrollment_id = %d AND is_passed = 1 AND status = 'graded'",
						$quiz_id,
						$enrollment_id
					) );
					if ( 0 === $passed ) {
						$pending_quizzes++;
					}
				}
			}

			if ( 'assignment' === $lesson->item_type ) {
				$passed = (int) $wpdb->get_var( $wpdb->prepare(
					"SELECT COUNT(*) FROM `{$t_sub}` WHERE lesson_id = %d AND enrollment_id = %d AND status = 'passed'",
					$lid,
					$enrollment_id
				) );
				if ( 0 === $passed ) {
					$pending_assignments++;
				}
			}
		}

		return array(
			'met'                 => ( 0 === $pending_lessons && 0 === $pending_quizzes && 0 === $pending_assignments ),
			'pending_lessons'     => $pending_lessons,
			'pending_quizzes'     => $pending_quizzes,
			'pending_assignments' => $pending_assignments,
		);
	}

	/**
	 * Completa oficialmente el curso para una matrícula y dispara aura_academy_course_completed.
	 *
	 * @return bool|WP_Error
	 */
	public static function complete_course( int $enrollment_id, bool $force = false ) {
		global $wpdb;

		$enrollment = Aura_Academy_Enrollments::get( $enrollment_id );
		if ( ! $enrollment ) {
			return new WP_Error( 'enrollment_not_found', __( 'Matrícula no encontrada.', 'aura-suite' ) );
		}
		if ( 'completed' === $enrollment->status ) {
			return true;
		}

		$course = Aura_Academy_Courses::get( (int) $enrollment->course_id, false );
		if ( ! $course ) {
			return new WP_Error( 'course_not_found', __( 'Curso no encontrado.', 'aura-suite' ) );
		}

		if ( ! $force && 'strict' === $course->completion_mode ) {
			$req = self::check_strict_requirements( $enrollment_id );
			if ( ! $req['met'] ) {
				return new WP_Error(
					'strict_requirements_pending',
					__( 'Aún tienes lecciones, quizzes o tareas aprobadas pendientes para completar este curso.', 'aura-suite' ),
					$req
				);
			}
		}

		$now = current_time( 'mysql' );
		$wpdb->update(
			$wpdb->prefix . 'aura_academy_enrollments',
			array(
				'status'       => 'completed',
				'progress_pct' => 100.00,
				'completed_at' => $now,
			),
			array( 'id' => $enrollment_id )
		);

		Aura_Academy_Audit::log( 'course_completed', 'enrollment', $enrollment_id, array(
			'course_id' => (int) $enrollment->course_id,
			'user_id'   => (int) $enrollment->user_id,
			'forced'    => $force,
		) );

		do_action( 'aura_academy_course_completed', $enrollment_id, (int) $enrollment->course_id, (int) $enrollment->user_id );

		return true;
	}

	/**
	 * Reinicia todo el progreso de una matrícula.
	 */
	public static function reset_progress( int $enrollment_id ) {
		global $wpdb;

		$enrollment = Aura_Academy_Enrollments::get( $enrollment_id );
		if ( ! $enrollment ) {
			return new WP_Error( 'enrollment_not_found', __( 'Matrícula no encontrada.', 'aura-suite' ) );
		}

		$wpdb->delete( $wpdb->prefix . self::TABLE, array( 'enrollment_id' => $enrollment_id ), array( '%d' ) );

		$new_status = ( 'completed' === $enrollment->status ) ? 'active' : $enrollment->status;
		$wpdb->update(
			$wpdb->prefix . 'aura_academy_enrollments',
			array(
				'progress_pct' => 0.00,
				'completed_at' => null,
				'status'       => $new_status,
			),
			array( 'id' => $enrollment_id )
		);

		Aura_Academy_Audit::log( 'progress_reset', 'enrollment', $enrollment_id, array(
			'course_id' => (int) $enrollment->course_id,
			'user_id'   => (int) $enrollment->user_id,
		) );

		return true;
	}

	/**
	 * Devuelve el detalle de progreso por lección de una matrícula.
	 *
	 * @return array{progress_pct:float, completed_lessons:int, total_lessons:int, lessons:array<int,object>}
	 */
	public static function get_enrollment_progress( int $enrollment_id ): array {
		global $wpdb;

		$enrollment = Aura_Academy_Enrollments::get( $enrollment_id );
		if ( ! $enrollment ) {
			return array( 'progress_pct' => 0.0, 'completed_lessons' => 0, 'total_lessons' => 0, 'lessons' => array() );
		}

		$t_lessons = $wpdb->prefix . 'aura_academy_lessons';
		$t_prog    = $wpdb->prefix . self::TABLE;

		$total_lessons = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM `{$t_lessons}` WHERE course_id = %d AND status = 'published'",
			(int) $enrollment->course_id
		) );

		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM `{$t_prog}` WHERE enrollment_id = %d",
			$enrollment_id
		) ) ?: array();

		$map       = array();
		$completed = 0;
		foreach ( $rows as $r ) {
			$r->enrollment_id     = (int) $r->enrollment_id;
			$r->lesson_id         = (int) $r->lesson_id;
			$r->user_id           = (int) $r->user_id;
			$r->watch_seconds     = (int) $r->watch_seconds;
			$r->last_position_sec = (int) $r->last_position_sec;
			$map[ $r->lesson_id ] = $r;
			if ( 'completed' === $r->status ) {
				$completed++;
			}
		}

		return array(
			'progress_pct'      => $enrollment->progress_pct,
			'completed_lessons' => $completed,
			'total_lessons'     => $total_lessons,
			'lessons'           => $map,
		);
	}
}
