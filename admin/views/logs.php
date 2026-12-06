<?php
/**
 * Activity Logs screen view.
 *
 * @package NexcodeShield
 *
 * @var array  $data      View data.
 * @var array  $rows      Log rows.
 * @var int    $total     Total matching rows.
 * @var string $category  Active category filter.
 * @var string $search    Active search term.
 * @var int    $paged     Current page.
 * @var int    $per_page  Page size.
 * @var int    $retention Retention days.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$rows           = $data['rows'];
$total          = $data['total'];
$category       = $data['category'];
$search_term    = $data['search'];
$current_page   = $data['paged'];
$rows_per_page  = $data['per_page'];
$retention      = $data['retention'];

$total_pages = max( 1, (int) ceil( $total / $rows_per_page ) );
$base_url    = admin_url( 'admin.php?page=saalsg-logs' );

$log_tabs = array(
	'all'      => __( 'All', 'nexcode-shield' ),
	'session'  => __( 'Session', 'nexcode-shield' ),
	'username' => __( 'Username', 'nexcode-shield' ),
	'policy'   => __( 'Policy', 'nexcode-shield' ),
	'security' => __( 'Security', 'nexcode-shield' ),
	'compat'   => __( 'Compatibility', 'nexcode-shield' ),
);
?>
<div class="wrap saalsg">
	<h1 class="saalsg-h1"><?php esc_html_e( 'Activity Logs', 'nexcode-shield' ); ?></h1>
	<p class="saalsg-subtle saalsg-subtle--lead">
		<?php esc_html_e( 'Security-relevant events. Passwords, cookies and session tokens are never recorded.', 'nexcode-shield' ); ?>
	</p>

	<form method="get" class="saalsg-logbar">
		<input type="hidden" name="page" value="saalsg-logs">
		<div class="saalsg-tabs">
			<?php foreach ( $log_tabs as $key => $label ) : ?>
				<a class="saalsg-tab <?php echo $category === $key ? 'is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( array( 'cat' => $key ), $base_url ) ); ?>"><?php echo esc_html( $label ); ?></a>
			<?php endforeach; ?>
		</div>
		<input type="search" name="s" value="<?php echo esc_attr( $search_term ); ?>" placeholder="<?php esc_attr_e( 'Search events…', 'nexcode-shield' ); ?>">
		<input type="hidden" name="cat" value="<?php echo esc_attr( $category ); ?>">
		<button type="submit" class="button"><?php esc_html_e( 'Search', 'nexcode-shield' ); ?></button>
	</form>

	<div class="saalsg-card">
		<table class="saalsg-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Time', 'nexcode-shield' ); ?></th>
					<th><?php esc_html_e( 'Event', 'nexcode-shield' ); ?></th>
					<th><?php esc_html_e( 'User', 'nexcode-shield' ); ?></th>
					<th><?php esc_html_e( 'Result', 'nexcode-shield' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $rows ) ) : ?>
					<tr><td colspan="4" class="saalsg-empty"><?php esc_html_e( 'No events match the current filter.', 'nexcode-shield' ); ?></td></tr>
				<?php else : ?>
					<?php foreach ( $rows as $row ) : ?>
						<tr>
							<td class="saalsg-subtle"><?php echo esc_html( $row->created_at ); ?></td>
							<td>
								<span class="saalsg-badge <?php echo esc_attr( $this->sev_class( $row->severity ) ); ?>"><?php echo esc_html( $this->sev_label( $row->severity ) ); ?></span>
								<?php echo esc_html( $row->description ); ?>
							</td>
							<td><?php echo esc_html( $row->user_label ? $row->user_label : __( 'system', 'nexcode-shield' ) ); ?></td>
							<td><?php echo esc_html( $row->result ); ?></td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
	</div>

	<div class="saalsg-pager">
		<span class="saalsg-subtle">
			<?php
			printf(
				/* translators: 1: shown count, 2: total, 3: retention days. */
				esc_html__( 'Showing %1$d of %2$d events · retention %3$d days', 'nexcode-shield' ),
				count( $rows ),
				(int) $total,
				(int) $retention
			);
			?>
		</span>
		<span class="saalsg-pager__btns">
			<?php
			$prev_disabled = $current_page <= 1;
			$next_disabled = $current_page >= $total_pages;
			$prev_url      = add_query_arg(
				array(
					'cat'   => $category,
					's'     => $search_term,
					'paged' => max( 1, $current_page - 1 ),
				),
				$base_url
			);
			$next_url = add_query_arg(
				array(
					'cat'   => $category,
					's'     => $search_term,
					'paged' => min( $total_pages, $current_page + 1 ),
				),
				$base_url
			);
			?>
			<a class="button <?php echo $prev_disabled ? 'disabled' : ''; ?>" <?php echo $prev_disabled ? '' : 'href="' . esc_url( $prev_url ) . '"'; ?>>&lsaquo; <?php esc_html_e( 'Prev', 'nexcode-shield' ); ?></a>
			<a class="button <?php echo $next_disabled ? 'disabled' : ''; ?>" <?php echo $next_disabled ? '' : 'href="' . esc_url( $next_url ) . '"'; ?>><?php esc_html_e( 'Next', 'nexcode-shield' ); ?> &rsaquo;</a>
		</span>
	</div>
</div>
