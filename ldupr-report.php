<?php
/**
 * Plugin Name: Reporte de usuarios y cursos inscritos LearnDash
 * Description: Lista de usuarios con cursos inscritos, iniciados, completados, último acceso y fecha de registro.
 * Version: 1.1.3
 * Author: Ismael Ramos
 * Text Domain: ldupr-report
 *
 * Requiere: LearnDash LMS activo y When Last Login
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; 
}

class LDUPR_Report {

	const META_LAST_LOGIN     = '_ldupr_last_login';
	// Meta key usado por el plugin "When Last Login" (probado en v1.2.3 y v1.3.0).
	const META_WLL_LAST_LOGIN = 'when_last_login';
	const PER_PAGE            = 20;

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_admin_page' ) );
		add_action( 'wp_login', array( $this, 'track_last_login' ), 10, 2 );
		add_action( 'admin_init', array( $this, 'maybe_export_csv' ) );
	}

	public function track_last_login( $user_login, $user ) {
		update_user_meta( $user->ID, self::META_LAST_LOGIN, time() );
	}

	private function get_last_login_timestamp( $user_id ) {
		$wll_login = get_user_meta( $user_id, self::META_WLL_LAST_LOGIN, true );

		if ( ! empty( $wll_login ) ) {
			return (int) $wll_login;
		}

		$own_login = get_user_meta( $user_id, self::META_LAST_LOGIN, true );

		return $own_login ? (int) $own_login : 0;
	}

	public function add_admin_page() {
		add_submenu_page(
			'users.php',
			'Reporte LearnDash',
			'Reporte LearnDash',
			'manage_options',
			'ldupr-report',
			array( $this, 'render_page' )
		);
	}

	private function get_user_course_stats( $user_id ) {
		global $wpdb;

		$stats = array(
			'enrolled'         => 0,
			'not_started'      => 0,
			'started'          => 0,
			'completed'        => 0,
			'avg_progress_pct' => 0,
		);

		if ( ! function_exists( 'learndash_user_get_enrolled_courses' ) ) {
			return $stats;
		}

		$course_ids = learndash_user_get_enrolled_courses( $user_id, array(), true );

		if ( empty( $course_ids ) || ! is_array( $course_ids ) ) {
			return $stats;
		}

		$stats['enrolled']     = count( $course_ids );
		$progress_pct_sum      = 0;

		$progress_meta = get_user_meta( $user_id, '_sfwd-course_progress', true );
		if ( ! is_array( $progress_meta ) ) {
			$progress_meta = array();
		}

		$activity_table      = $wpdb->prefix . 'learndash_user_activity';
		$has_activity_table  = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $activity_table ) ) === $activity_table;

		foreach ( $course_ids as $course_id ) {

			$is_completed = function_exists( 'learndash_course_completed' )
				? learndash_course_completed( $user_id, $course_id )
				: false;

			if ( function_exists( 'learndash_course_progress' ) ) {
				$progress = learndash_course_progress(
					array(
						'user_id'   => $user_id,
						'course_id' => $course_id,
						'array'     => true,
					)
				);
				if ( ! empty( $progress['percentage'] ) ) {
					$progress_pct_sum += (float) $progress['percentage'];
				} elseif ( $is_completed ) {
					$progress_pct_sum += 100;
				}
			}

			if ( $is_completed ) {
				$stats['completed']++;
				continue;
			}

			$started = false;

			$course_progress_entry = isset( $progress_meta[ $course_id ] ) ? $progress_meta[ $course_id ] : array();
			$completed_steps       = isset( $course_progress_entry['completed'] ) ? (int) $course_progress_entry['completed'] : 0;

			if ( function_exists( 'learndash_course_get_completed_steps' ) ) {
				$completed_steps = max( $completed_steps, (int) learndash_course_get_completed_steps( $user_id, $course_id, $course_progress_entry ) );
			}

			if ( $completed_steps > 0 ) {
				$started = true;
			}

			if ( ! $started && $has_activity_table ) {
				$activity_started = $wpdb->get_var(
					$wpdb->prepare(
						"SELECT activity_started FROM {$activity_table} WHERE user_id = %d AND post_id = %d AND activity_type = 'course' ORDER BY activity_id DESC LIMIT 1",
						$user_id,
						$course_id
					)
				);

				if ( ! empty( $activity_started ) ) {
					$started = true;
				}
			}

			if ( $started ) {
				$stats['started']++;
			}
		}

		if ( $stats['enrolled'] > 0 ) {
			$stats['avg_progress_pct'] = round( $progress_pct_sum / $stats['enrolled'] );
		}

		$stats['not_started'] = $stats['enrolled'] - $stats['started'] - $stats['completed'];

		return $stats;
	}

	private function get_user_roles_display( $user ) {
		global $wp_roles;

		if ( empty( $user->roles ) ) {
			return '—';
		}

		$names = array();
		foreach ( $user->roles as $role_slug ) {
			$names[] = isset( $wp_roles->role_names[ $role_slug ] )
				? translate_user_role( $wp_roles->role_names[ $role_slug ] )
				: $role_slug;
		}

		return implode( ', ', $names );
	}

	private function get_users_query_args( $search, $role = '' ) {
		$args = array(
			'orderby' => 'ID',
			'order'   => 'ASC',
		);

		if ( $search ) {
			$args['search']         = '*' . esc_attr( $search ) . '*';
			$args['search_columns'] = array( 'user_login', 'user_email', 'display_name' );
		}

		if ( $role ) {
			$args['role'] = $role;
		}

		return $args;
	}

	private function get_roles_in_use() {
		global $wp_roles;

		$counts     = count_users();
		$roles_used = array();

		if ( ! empty( $counts['avail_roles'] ) ) {
			foreach ( $counts['avail_roles'] as $role_slug => $count ) {
				if ( $count > 0 ) {
					$roles_used[ $role_slug ] = isset( $wp_roles->role_names[ $role_slug ] )
						? translate_user_role( $wp_roles->role_names[ $role_slug ] )
						: $role_slug;
				}
			}
		}

		return $roles_used;
	}

	public function render_page() {

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'No tienes permisos suficientes para ver esta página.' );
		}

		$learndash_active = function_exists( 'learndash_user_get_enrolled_courses' );

		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$role   = isset( $_GET['role'] ) ? sanitize_key( wp_unslash( $_GET['role'] ) ) : '';
		$paged  = isset( $_GET['paged'] ) ? max( 1, intval( $_GET['paged'] ) ) : 1;

		$roles_in_use = $this->get_roles_in_use();
		if ( ! isset( $roles_in_use[ $role ] ) ) {
			$role = '';
		}

		$args             = $this->get_users_query_args( $search, $role );
		$args['number']   = self::PER_PAGE;
		$args['paged']    = $paged;
		$user_query        = new WP_User_Query( $args );
		$users             = $user_query->get_results();
		$total_users       = $user_query->get_total();
		$total_pages       = (int) ceil( $total_users / self::PER_PAGE );
		$export_nonce      = wp_create_nonce( 'ldupr_export' );

		echo '<div class="wrap">';
		echo '<h1>Reporte de Usuarios LearnDash</h1>';

		if ( ! $learndash_active ) {
			echo '<div class="notice notice-error"><p>No se detectó LearnDash activo. Los datos de cursos no se podrán calcular.</p></div>';
		}

		echo '<p>El "Último acceso" se toma del plugin "When Last Login" si está activo (incluye su historial previo); si no, se usa un registro propio que solo cuenta desde que este plugin se activó.</p>';

		echo '<form method="get" style="margin-bottom:10px;">';
		echo '<input type="hidden" name="page" value="ldupr-report" />';
		echo '<p class="search-box">';
		echo '<input type="search" name="s" value="' . esc_attr( $search ) . '" placeholder="Buscar por nombre, usuario o email" />';
		echo ' <select name="role">';
		echo '<option value="">Todos los roles</option>';
		foreach ( $roles_in_use as $role_slug => $role_name ) {
			echo '<option value="' . esc_attr( $role_slug ) . '"' . selected( $role, $role_slug, false ) . '>' . esc_html( $role_name ) . '</option>';
		}
		echo '</select>';
		echo ' <input type="submit" class="button" value="Buscar" />';
		if ( $search || $role ) {
			echo ' <a href="' . esc_url( admin_url( 'users.php?page=ldupr-report' ) ) . '" class="button">Limpiar</a>';
		}
		echo '</p>';
		echo '</form>';

		$export_url = add_query_arg(
			array(
				'page'         => 'ldupr-report',
				's'            => $search,
				'role'         => $role,
				'ldupr_export' => '1',
				'_wpnonce'     => $export_nonce,
			),
			admin_url( 'users.php' )
		);
		echo '<p><a href="' . esc_url( $export_url ) . '" class="button button-secondary">Exportar CSV (todos los resultados)</a></p>';

		echo '<table class="wp-list-table widefat fixed striped">';
		echo '<thead><tr>
				<th>ID</th>
				<th>Username</th>
				<th>Nombre</th>
				<th>Apellido</th>
				<th>Email</th>
				<th>Rol(es)</th>
				<th>Cursos inscritos</th>
				<th>Cursos no iniciados</th>
				<th>Cursos iniciados pero no terminados</th>
				<th>Cursos completados</th>
				<th>% Progreso global</th>
				<th>Último acceso</th>
				<th>Fecha de registro</th>
			</tr></thead><tbody>';

		if ( empty( $users ) ) {
			echo '<tr><td colspan="13">No se encontraron usuarios.</td></tr>';
		}

		foreach ( $users as $user ) {

			$stats               = $this->get_user_course_stats( $user->ID );
			$last_login          = $this->get_last_login_timestamp( $user->ID );
			$last_login_display  = $last_login ? date_i18n( 'd/m/Y H:i', $last_login ) : 'Sin registro aún';
			$registered_display  = $user->user_registered ? date_i18n( 'd/m/Y', strtotime( $user->user_registered ) ) : '—';
			$roles_display       = $this->get_user_roles_display( $user );

			echo '<tr>';
			echo '<td>' . (int) $user->ID . '</td>';
			echo '<td>' . esc_html( $user->user_login ) . '</td>';
			echo '<td>' . esc_html( $user->first_name ) . '</td>';
			echo '<td>' . esc_html( $user->last_name ) . '</td>';
			echo '<td>' . esc_html( $user->user_email ) . '</td>';
			echo '<td>' . esc_html( $roles_display ) . '</td>';
			echo '<td>' . (int) $stats['enrolled'] . '</td>';
			echo '<td>' . (int) $stats['not_started'] . '</td>';
			echo '<td>' . (int) $stats['started'] . '</td>';
			echo '<td>' . (int) $stats['completed'] . '</td>';
			echo '<td>' . (int) $stats['avg_progress_pct'] . '%</td>';
			echo '<td>' . esc_html( $last_login_display ) . '</td>';
			echo '<td>' . esc_html( $registered_display ) . '</td>';
			echo '</tr>';
		}

		echo '</tbody></table>';

		if ( $total_pages > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">';
			echo paginate_links(
				array(
					'base'    => add_query_arg( 'paged', '%#%' ),
					'format'  => '',
					'current' => $paged,
					'total'   => $total_pages,
				)
			);
			echo '</div></div>';
		}

		echo '</div>';
	}

	public function maybe_export_csv() {

		if ( ! isset( $_GET['page'] ) || 'ldupr-report' !== $_GET['page'] ) {
			return;
		}
		if ( ! isset( $_GET['ldupr_export'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'No tienes permisos suficientes.' );
		}
		if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'ldupr_export' ) ) {
			wp_die( 'Enlace de exportación inválido o caducado, vuelve a generarlo desde la página de reporte.' );
		}

		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$role   = isset( $_GET['role'] ) ? sanitize_key( wp_unslash( $_GET['role'] ) ) : '';

		$roles_in_use = $this->get_roles_in_use();
		if ( ! isset( $roles_in_use[ $role ] ) ) {
			$role = '';
		}

		$args   = $this->get_users_query_args( $search, $role );
		$args['number'] = -1;

		$users = get_users( $args );

		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=reporte-usuarios-learndash-' . gmdate( 'Y-m-d' ) . '.csv' );

		$output = fopen( 'php://output', 'w' );
		fwrite( $output, "\xEF\xBB\xBF" ); 

		fputcsv( $output, array( 'ID', 'Username', 'Nombre', 'Apellido', 'Email', 'Rol(es)', 'Cursos inscritos', 'Cursos no iniciados', 'Cursos iniciados pero no terminados', 'Cursos completados', '% Progreso global', 'Último acceso', 'Fecha de registro' ) );

		foreach ( $users as $user ) {
			$stats              = $this->get_user_course_stats( $user->ID );
			$last_login         = $this->get_last_login_timestamp( $user->ID );
			$last_login_display = $last_login ? date_i18n( 'd/m/Y H:i', $last_login ) : 'Sin registro aún';
			$registered_display = $user->user_registered ? date_i18n( 'd/m/Y', strtotime( $user->user_registered ) ) : '—';
			$roles_display      = $this->get_user_roles_display( $user );

			fputcsv(
				$output,
				array(
					$user->ID,
					$user->user_login,
					$user->first_name,
					$user->last_name,
					$user->user_email,
					$roles_display,
					$stats['enrolled'],
					$stats['not_started'],
					$stats['started'],
					$stats['completed'],
					$stats['avg_progress_pct'] . '%',
					$last_login_display,
					$registered_display,
				)
			);
		}

		fclose( $output );
		exit;
	}
}

new LDUPR_Report();
