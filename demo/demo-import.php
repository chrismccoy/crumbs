<?php
/**
 * Crumbs demo content importer. Run with: wp eval-file demo/demo-import.php [reset|purge|verify] [count=N] [seed=N] [no-comments]
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

/**
 * Builds, verifies, and removes the Crumbs demo site.
 */
final class Crumbs_Demo_Import {

	const FLAG         = '_crumbs_demo';
	const BACKUP       = '_crumbs_demo_settings_backup';
	const STATE        = '_crumbs_demo_state';
	const POST_COUNT   = 50;
	const KINDS        = array( 'standard', 'gallery', 'code', 'video', 'image' );
	const CACHE_GROUPS = array( 'nav', 'related', 'widgets_terms', 'widgets_posts', 'widgets_years' );
	const WIDGET_BASES = array( 'crumbs_categories', 'crumbs_tag_cloud', 'crumbs_random_posts', 'crumbs_archive_years' );
	const LOCATIONS    = array( 'primary', 'sidebar-nav', 'footer-explore', 'footer-community', 'footer-about' );

	/**
	 * Parsed options.
	 *
	 * @var array
	 */
	private $opts = array();

	/**
	 * Anchor timestamp: today 00:00 UTC.
	 *
	 * @var int
	 */
	private $anchor = 0;

	/**
	 * Created items keyed by kind.
	 *
	 * @var array
	 */
	private $made = array(
		'users' => array(),
		'cats'  => array(),
		'tags'  => array(),
		'pages' => array(),
		'posts' => array(),
	);

	/**
	 * Counters for the summary line.
	 *
	 * @var array
	 */
	private $stats = array(
		'posts'    => 0,
		'images'   => 0,
		'failed'   => 0,
		'comments' => 0,
	);

	/**
	 * Hashes of downloaded photos, to keep every photo unique.
	 *
	 * @var array
	 */
	private $hashes = array();

	/**
	 * Final picsum seeds after re-seeding duplicates.
	 *
	 * @var array
	 */
	private $resolved = array();

	/**
	 * Verify failures.
	 *
	 * @var array
	 */
	private $problems = array();

	/**
	 * Entry point.
	 */
	public static function run( array $args ): void {
		$self = new self();
		$self->main( $args );
	}

	/**
	 * Dispatch on arguments.
	 */
	private function main( array $args ): void {
		if ( is_multisite() ) {
			WP_CLI::error( 'Multisite is not supported: demo users are network-wide and wp_delete_user() only removes them from one site.' );
		}

		$this->opts   = $this->parse_args( $args );
		$this->anchor = strtotime( gmdate( 'Y-m-d 00:00:00' ) . ' UTC' );

		$this->load_runtime();

		if ( $this->opts['verify'] ) {
			$this->verify();
			return;
		}

		$exists = $this->demo_exists();

		if ( $this->opts['purge'] ) {
			$this->purge();
			WP_CLI::success( 'Demo content purged and settings restored.' );
			return;
		}

		if ( $exists && ! $this->opts['reset'] ) {
			WP_CLI::error( 'Demo content already exists. Pass "reset" to delete it and import again, or "purge" to delete it and stop.' );
		}

		if ( $exists ) {
			$this->purge();
		}

		$this->import();
	}

	/**
	 * Parse positional arguments.
	 */
	private function parse_args( array $args ): array {
		$opts = array(
			'reset'       => false,
			'purge'       => false,
			'verify'      => false,
			'no_comments' => false,
			'count'       => self::POST_COUNT,
			'seed'        => 1,
		);

		foreach ( $args as $arg ) {
			$arg = (string) $arg;
			if ( 'reset' === $arg || 'purge' === $arg || 'verify' === $arg ) {
				$opts[ $arg ] = true;
			} elseif ( 'no-comments' === $arg ) {
				$opts['no_comments'] = true;
			} elseif ( 0 === strpos( $arg, 'count=' ) ) {
				$opts['count'] = max( 1, min( self::POST_COUNT, (int) substr( $arg, 6 ) ) );
			} elseif ( 0 === strpos( $arg, 'seed=' ) ) {
				$opts['seed'] = (int) substr( $arg, 5 );
			} else {
				WP_CLI::error( sprintf( 'Unknown argument "%s". Use reset, purge, verify, no-comments, count=N, seed=N.', $arg ) );
			}
		}

		return $opts;
	}

	/**
	 * Load admin includes and pick an administrator.
	 */
	private function load_runtime(): void {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/user.php';

		if ( ! get_current_user_id() ) {
			$admins = get_users(
				array(
					'role'    => 'administrator',
					'number'  => 1,
					'orderby' => 'ID',
					'order'   => 'ASC',
					'fields'  => 'ID',
				)
			);
			if ( empty( $admins ) ) {
				WP_CLI::error( 'No administrator account found.' );
			}
			wp_set_current_user( (int) $admins[0] );
		}
	}

	/**
	 * Seed the generator for one item.
	 */
	private function seed( string $type, $index ): void {
		mt_srand( crc32( "{$this->opts['seed']}:{$type}:{$index}" ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_seeding_mt_srand -- Seeded runs must repeat exactly.
		mt_rand(); // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_mt_rand -- Discard the first biased draw after seeding.
	}

	/**
	 * Seeded random integer.
	 */
	private function rand( int $min, int $max ): int {
		return mt_rand( $min, $max ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_mt_rand -- Seeded, repeatable demo data.
	}

	/**
	 * True when any demo item or state exists.
	 */
	private function demo_exists(): bool {
		if ( false !== get_option( self::STATE, false ) || false !== get_option( self::BACKUP, false ) ) {
			return true;
		}
		if ( ! empty( $this->flagged_posts( 1 ) ) ) {
			return true;
		}
		if ( ! empty( $this->flagged_users() ) ) {
			return true;
		}
		return ! empty( $this->flagged_terms() );
	}

	/**
	 * IDs of flagged posts of every type.
	 */
	private function flagged_posts( int $limit = -1, array $types = array( 'post', 'page', 'attachment', 'nav_menu_item' ) ): array {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'        => $types,
					'post_status'      => 'any',
					'posts_per_page'   => $limit,
					'fields'           => 'ids',
					'meta_key'         => self::FLAG, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Demo lookups are rare CLI runs.
					'no_found_rows'    => true,
					'suppress_filters' => true,
					'orderby'          => 'ID',
					'order'            => 'ASC',
				)
			)
		);
	}

	/**
	 * IDs of flagged users.
	 */
	private function flagged_users(): array {
		return array_map(
			'intval',
			get_users(
				array(
					'meta_key' => self::FLAG, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Demo lookups are rare CLI runs.
					'fields'   => 'ID',
				)
			)
		);
	}

	/**
	 * Flagged terms as WP_Term objects.
	 */
	private function flagged_terms(): array {
		$terms = get_terms(
			array(
				'taxonomy'   => array( 'category', 'post_tag', 'nav_menu' ),
				'hide_empty' => false,
				'meta_key'   => self::FLAG, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Demo lookups are rare CLI runs.
			)
		);
		return is_array( $terms ) ? $terms : array();
	}

	/**
	 * Full import in the documented order.
	 */
	private function import(): void {
		if ( ! defined( 'WP_IMPORTING' ) ) {
			define( 'WP_IMPORTING', true );
		}

		wp_defer_term_counting( true );
		wp_defer_comment_counting( true );

		$this->backup_settings();
		$this->remove_default_content();
		$this->create_users();
		$this->create_terms();
		$this->create_pages();
		$this->create_posts();
		$this->create_media();
		$this->write_meta();
		if ( ! $this->opts['no_comments'] ) {
			$this->create_comments();
		}
		$this->create_menus_and_widgets();
		$this->apply_customizer();

		wp_defer_term_counting( false );
		wp_defer_comment_counting( false );

		$this->clear_caches();

		WP_CLI::success(
			sprintf(
				'Imported %d posts, %d images, %d comments; %d failed downloads; seed=%d.',
				$this->stats['posts'],
				$this->stats['images'],
				$this->stats['comments'],
				$this->stats['failed'],
				$this->opts['seed']
			)
		);
	}

	/**
	 * Names of the options the backup covers.
	 */
	private function backup_keys(): array {
		$keys = array(
			'theme_mods_' . get_stylesheet(),
			'site_logo',
			'sidebars_widgets',
			'blogname',
			'blogdescription',
			'site_icon',
			'show_on_front',
			'page_on_front',
			'page_for_posts',
		);
		foreach ( self::WIDGET_BASES as $base ) {
			$keys[] = 'widget_' . $base;
		}
		return $keys;
	}

	/**
	 * Save current settings once, and snapshot cron.
	 */
	private function backup_settings(): void {
		if ( false === get_option( self::BACKUP, false ) ) {
			$backup  = array();
			$missing = new stdClass();
			foreach ( $this->backup_keys() as $key ) {
				$value          = get_option( $key, $missing );
				$backup[ $key ] = array(
					'exists' => $value !== $missing,
					'value'  => $value !== $missing ? $value : null,
				);
			}
			add_option( self::BACKUP, $backup, '', false );
		}

		$cron = array();
		foreach ( (array) _get_cron_array() as $events ) {
			foreach ( (array) $events as $hook => $instances ) {
				foreach ( (array) $instances as $sig => $unused ) {
					$cron[] = $hook . '|' . $sig;
				}
			}
		}

		$this->set_state(
			array(
				'cron'    => $cron,
				'widgets' => array(),
			)
		);
	}

	/**
	 * Read importer state.
	 */
	private function state(): array {
		$state = get_option( self::STATE, array() );
		return is_array( $state ) ? $state : array();
	}

	/**
	 * Merge keys into importer state.
	 */
	private function set_state( array $changes ): void {
		$state = array_merge( $this->state(), $changes );
		if ( false === get_option( self::STATE, false ) ) {
			add_option( self::STATE, $state, '', false );
			return;
		}
		update_option( self::STATE, $state, false );
	}

	/**
	 * Permanently delete core's untouched sample content.
	 */
	private function remove_default_content(): void {
		$hello = get_page_by_path( 'hello-world', OBJECT, 'post' );
		if ( $hello && 'Hello world!' === $hello->post_title && $hello->post_date_gmt === $hello->post_modified_gmt && ! get_post_meta( $hello->ID, self::FLAG, true ) ) {
			wp_delete_post( $hello->ID, true );
		}

		$sample = get_page_by_path( 'sample-page', OBJECT, 'page' );
		if ( $sample && 'Sample Page' === $sample->post_title && $sample->post_date_gmt === $sample->post_modified_gmt ) {
			wp_delete_post( $sample->ID, true );
		}

		$default = get_comment( 1 );
		if ( $default && 'A WordPress Commenter' === $default->comment_author && 'wapuu@wordpress.example' === $default->comment_author_email ) {
			wp_delete_comment( 1, true );
		}
	}

	/**
	 * Demo authors.
	 */
	private function authors(): array {
		return array(
			'ines'  => array( 'ines.alvarez', 'Inês', 'Alvarez', 'Editor-in-chief at Quillwork. Writes about drafting, editing, and the patience both of them need. Keeps a commonplace book and a very full pencil cup.' ),
			'theo'  => array( 'theo.marsh', 'Theo', 'Marsh', 'Front-end developer and performance nerd. Maintains the studio build tools and quietly deletes JavaScript nobody asked for.' ),
			'june'  => array( 'june.okafor', 'June', 'Okafor', 'Photographer working mostly on film. Shoots coastlines, streets, and strangers who say yes, then develops everything in a borrowed darkroom.' ),
			'felix' => array( 'felix.brandt', 'Felix', 'Brandt', 'Type designer and weekend letterpress printer. Collects wood type, argues about kerning, and loses every argument about ligatures.' ),
			'sana'  => array( 'sana.iqbal', 'Sana', 'Iqbal', 'Motion designer who studies open movies frame by frame. Teaches an evening class on storyboarding and timing.' ),
			'owen'  => array( 'owen.pike', 'Owen', 'Pike', 'Designer and essayist interested in slow software, quiet interfaces, and websites that load before the kettle boils.' ),
		);
	}

	/**
	 * Create the author accounts.
	 */
	private function create_users(): void {
		$i = 0;
		foreach ( $this->authors() as $key => list( $login, $first, $last, $bio ) ) {
			$this->seed( 'user', $i++ );
			$id = wp_insert_user(
				array(
					'user_login'   => $login,
					'user_pass'    => wp_generate_password( 24 ),
					'user_email'   => $login . '@example.com',
					'first_name'   => $first,
					'last_name'    => $last,
					'display_name' => $first . ' ' . $last,
					'nickname'     => $first,
					'description'  => $bio,
					'role'         => 'author',
				)
			);
			if ( is_wp_error( $id ) ) {
				WP_CLI::warning( 'User ' . $login . ': ' . $id->get_error_message() );
				continue;
			}
			update_user_meta( $id, self::FLAG, '1' );
			$this->made['users'][ $key ] = (int) $id;
		}
	}

	/**
	 * Category definitions: slug => name, description, icon.
	 */
	private function categories(): array {
		return array(
			'writing-craft'   => array( 'Writing Craft', 'Drafting, editing, and the daily habits behind sentences that read easily.', 'fa-pen-nib' ),
			'design-notes'    => array( 'Design Notes', 'Grids, colour, and interface decisions, written up while they are still fresh.', '' ),
			'code-tools'      => array( 'Code & Tools', 'Small, dependable snippets and the tools we reach for every working day.', '' ),
			'photography'     => array( 'Photography', 'Film rolls, contact sheets, and the light we keep chasing.', '' ),
			'typography'      => array( 'Typography', 'Typefaces, pairings, and the tiny adjustments that make text comfortable to read.', 'fa-font' ),
			'web-performance' => array( 'Web Performance', 'Measuring and trimming the milliseconds between a click and a readable page.', '' ),
			'film-motion'     => array( 'Film & Motion', 'Open movies, animation studies, and notes on pacing and timing.', '' ),
			'field-trips'     => array( 'Field Trips', 'Sketchbooks and photos from museums, harbours, and long walks.', '' ),
			'reading-list'    => array( 'Reading List', 'Books, newsletters, and long reads worth your evening.', 'fa-book-open' ),
			'interviews'      => array( 'Interviews', 'Conversations with makers about their tools, habits, and hard lessons.', '' ),
			'studio-life'     => array( 'Studio Life', 'Routines, desks, and the small rituals that keep a studio running.', '' ),
			'essays'          => array( 'Essays', 'Longer pieces on attention, craft, and building a slower web.', '' ),
		);
	}

	/**
	 * Tag definitions grouped by category: slug => name, icon.
	 */
	private function tags(): array {
		return array(
			'writing-craft'   => array(
				'drafting'     => array( 'Drafting', 'fa-pencil' ),
				'editing'      => array( 'Editing', '' ),
				'first-drafts' => array( 'First drafts', '' ),
				'voice'        => array( 'Voice', '' ),
			),
			'design-notes'    => array(
				'grids'      => array( 'Grids', '' ),
				'color'      => array( 'Colour', 'fa-palette' ),
				'interfaces' => array( 'Interfaces', '' ),
				'sketching'  => array( 'Sketching', '' ),
			),
			'code-tools'      => array(
				'javascript'   => array( 'JavaScript', '' ),
				'php'          => array( 'PHP', '' ),
				'css'          => array( 'CSS', 'fa-code' ),
				'command-line' => array( 'Command line', '' ),
			),
			'photography'     => array(
				'film-photography' => array( 'Film photography', '' ),
				'street'           => array( 'Street', '' ),
				'light'            => array( 'Light', '' ),
				'darkroom'         => array( 'Darkroom', 'fa-flask' ),
			),
			'typography'      => array(
				'type-pairing'   => array( 'Type pairing', '' ),
				'serif'          => array( 'Serif', '' ),
				'variable-fonts' => array( 'Variable fonts', '' ),
				'kerning'        => array( 'Kerning', 'fa-text-width' ),
			),
			'web-performance' => array(
				'core-web-vitals'    => array( 'Core Web Vitals', '' ),
				'caching'            => array( 'Caching', 'fa-bolt' ),
				'image-optimisation' => array( 'Image optimisation', '' ),
				'lighthouse'         => array( 'Lighthouse', '' ),
			),
			'film-motion'     => array(
				'blender'     => array( 'Blender', '' ),
				'animation'   => array( 'Animation', '' ),
				'open-movies' => array( 'Open movies', 'fa-film' ),
				'storyboards' => array( 'Storyboards', '' ),
			),
			'field-trips'     => array(
				'travel'    => array( 'Travel', '' ),
				'museums'   => array( 'Museums', '' ),
				'walking'   => array( 'Walking', '' ),
				'notebooks' => array( 'Notebooks', 'fa-book' ),
			),
			'reading-list'    => array(
				'books'       => array( 'Books', '' ),
				'newsletters' => array( 'Newsletters', '' ),
				'long-reads'  => array( 'Long reads', '' ),
				'libraries'   => array( 'Libraries', '' ),
			),
			'interviews'      => array(
				'makers'        => array( 'Makers', 'fa-hammer' ),
				'studio-visits' => array( 'Studio visits', '' ),
				'q-and-a'       => array( 'Q&A', '' ),
				'careers'       => array( 'Careers', '' ),
			),
			'studio-life'     => array(
				'routines'           => array( 'Routines', '' ),
				'tools-of-the-trade' => array( 'Tools of the trade', '' ),
				'workspace'          => array( 'Workspace', '' ),
				'rituals'            => array( 'Rituals', '' ),
			),
			'essays'          => array(
				'attention' => array( 'Attention', 'fa-eye' ),
				'slow-web'  => array( 'Slow web', '' ),
				'craft'     => array( 'Craft', '' ),
				'memory'    => array( 'Memory', '' ),
			),
		);
	}

	/**
	 * Create categories and tags.
	 */
	private function create_terms(): void {
		$i = 0;
		foreach ( $this->categories() as $slug => list( $name, $desc, $icon ) ) {
			$this->seed( 'term', 'cat-' . $i );
			++$i;
			$id = $this->insert_term( $name, 'category', $slug, $desc, $icon );
			if ( $id ) {
				$this->made['cats'][ $slug ] = $id;
			}
		}

		$i = 0;
		foreach ( $this->tags() as $cat_slug => $group ) {
			foreach ( $group as $slug => list( $name, $icon ) ) {
				$this->seed( 'term', 'tag-' . $i );
				$desc = 0 === $i % 3 ? sprintf( 'Notes tagged %s, from quick tips to longer write-ups.', strtolower( $name ) ) : '';
				$id   = $this->insert_term( $name, 'post_tag', $slug, $desc, $icon );
				if ( $id ) {
					$this->made['tags'][ $slug ] = $id;
				}
				++$i;
			}
		}
	}

	/**
	 * Insert one flagged term with its optional icon.
	 */
	private function insert_term( string $name, string $taxonomy, string $slug, string $desc, string $icon ): int {
		$result = wp_insert_term(
			$name,
			$taxonomy,
			array(
				'slug'        => $slug,
				'description' => $desc,
			)
		);
		if ( is_wp_error( $result ) ) {
			WP_CLI::warning( "Term {$slug}: " . $result->get_error_message() );
			return 0;
		}
		$id = (int) $result['term_id'];
		update_term_meta( $id, self::FLAG, '1' );

		$icon = crumbs_sanitize_fa_icon( $icon );
		if ( '' !== $icon ) {
			update_term_meta( $id, 'crumbs_icon', $icon );
		}
		return $id;
	}

	/**
	 * Standard pages.
	 */
	private function page_defs(): array {
		return array(
			'about'   => array(
				'About Quillwork',
				'A small studio journal about writing, design, and code, published most weekdays since 2019.',
				'<p>Quillwork started as a shared notebook between six friends who kept sending each other the same kind of link: a well-set paragraph, a clever bit of CSS, a photo taken in exactly the right light. The notebook became a website, and the website became a habit.</p><h2>What we write about</h2><ul><li>Writing craft, from first drafts to the fourth edit</li><li>Design and typography for people who read on screens</li><li>Small, dependable code and the tools around it</li><li>Photography, film, and open movies worth studying</li></ul><h2>How we work</h2><p>Every post is written by one of us, edited by another, and read aloud before it goes out. We do not run ads, and we do not publish anything we would not want to read ourselves.</p><blockquote><p>Typography exists to honor content.</p><cite>Robert Bringhurst, The Elements of Typographic Style</cite></blockquote>',
			),
			'contact' => array(
				'Contact',
				'Questions, corrections, or a story we should cover? We read everything.',
				'<p>The quickest way to reach the studio is email. We answer most messages within two working days.</p><h2>Studio details</h2><ul><li><strong>Email:</strong> <a href="mailto:hello@example.com">hello@example.com</a></li><li><strong>Phone:</strong> 555-0142</li><li><strong>Address:</strong> 42 Inkwell Lane, Unit 0, Faketown, OR 00000</li><li><strong>Studio hours:</strong> Monday to Thursday, 9:00 to 17:00 Pacific</li></ul><p>For corrections, please include the post title and the sentence in question. For pitches, send three lines about the idea and one link to something you have written.</p>',
			),
			'privacy' => array(
				'Privacy',
				'What this site stores about you, and for how long.',
				'<p>Quillwork collects as little as possible. We do not use advertising trackers or third-party analytics.</p><h2>Comments</h2><p>When you leave a comment we store the name, email address, and comment text you provide. Your email address is never published.</p><h2>Likes and views</h2><p>The like button and view counter use a small cookie so the same visit is not counted twice. The cookie holds no personal information.</p><p>Questions about your data can go to <a href="mailto:privacy@example.com">privacy@example.com</a>.</p>',
			),
		);
	}

	/**
	 * Create the standard pages.
	 */
	private function create_pages(): void {
		$author = $this->made['users']['ines'] ?? get_current_user_id();
		$i      = 0;
		foreach ( $this->page_defs() as $slug => list( $title, $excerpt, $content ) ) {
			$this->seed( 'page', $i );
			$gmt = gmdate( 'Y-m-d H:i:s', $this->anchor - ( 400 + 30 * $i ) * DAY_IN_SECONDS - $this->rand( 3600, 40000 ) );
			$id  = wp_insert_post(
				array(
					'post_type'      => 'page',
					'post_status'    => 'publish',
					'post_title'     => $title,
					'post_name'      => $slug,
					'post_excerpt'   => $excerpt,
					'post_content'   => wp_slash( $content ),
					'post_author'    => $author,
					'post_date'      => get_date_from_gmt( $gmt ),
					'post_date_gmt'  => $gmt,
					'comment_status' => 'closed',
					'ping_status'    => 'closed',
					'menu_order'     => $i,
				),
				true
			);
			++$i;
			if ( is_wp_error( $id ) ) {
				WP_CLI::warning( "Page {$slug}: " . $id->get_error_message() );
				continue;
			}
			update_post_meta( $id, self::FLAG, 'page:' . $slug );
			$this->made['pages'][ $slug ] = (int) $id;
		}
	}

	/**
	 * Hand-written post data by kind: title, excerpt, category, lede, extra.
	 */
	private function post_defs(): array {
		return array(
			'standard' => array(
				array( 'The Case for Writing Badly First', 'Why the fastest route to a good draft runs straight through a terrible one.', 'writing-craft', 'Every good piece we have published started as something embarrassing. The trick is not avoiding the bad draft; it is getting through it before lunch.', 'owen' ),
				array( 'Notes on Attention in a Noisy Decade', 'A short essay on protecting the hours where real work actually happens.', 'essays', 'Attention is the only budget that never grows. We spent a month tracking where ours went, and the answer was mostly tabs.', 'owen' ),
				array( 'Ten Books That Changed How We Edit', 'A reading list for anyone who has ever stared too long at a paragraph.', 'reading-list', 'We asked everyone in the studio for the one book they would hand a new editor. We got ten answers and one long argument about Strunk.', 'ines' ),
				array( 'What a Paper Prototype Still Teaches', 'Scissors, tape, and index cards expose design problems faster than any tool.', 'design-notes', 'Before a single pixel moved, our last redesign lived on a kitchen table as forty index cards. Half of them did not survive the first test.', 'owen' ),
				array( 'In Conversation with a Letterpress Printer', 'Forty years of lead type, ink, and patience, in her own words.', 'interviews', 'Her shop smells of ink and machine oil, and every drawer is labelled by hand. We talked for three hours and barely covered the first decade.', 'felix' ),
				array( 'Our Studio Morning Routine, Honestly', 'Coffee, a closed inbox, and ninety minutes before anyone says a word.', 'studio-life', 'Nobody in the studio opens email before ten. It started as an experiment and turned into the one rule we never break.', 'ines' ),
				array( 'How to Edit Your Own Work Without Hating It', 'A practical checklist for the second, third, and fourth pass.', 'writing-craft', 'Self-editing works best when each pass has one job. Structure first, sentences second, words last, and commas only when you are rested.', 'ines' ),
				array( 'The Slow Web Is Not a Nostalgia Project', 'Small, fast, personal websites are a design choice with a future.', 'essays', 'People hear “slow web” and picture guestbooks and marquee tags. What we mean is simpler: pages that respect the reader’s time and attention.', 'owen' ),
				array( 'Newsletters Worth Opening Every Week', 'The handful of inboxes we still read with a cup of tea.', 'reading-list', 'We unsubscribed from almost everything last spring. These are the newsletters that earned their way back in.', 'ines' ),
				array( 'Five Questions for a Type Designer', 'On revivals, variable axes, and the letter that took a year.', 'interviews', 'His latest family took four years and one very stubborn lowercase g. We asked him five questions and he answered each with a sketch.', 'felix' ),
			),
			'gallery'  => array(
				array( 'A Week of Morning Light on the Coast', 'Thirty rolls, one tripod, and the hour before the town wakes up.', 'photography', 'For seven mornings we were on the beach before the bakery opened. The light changed every day; the gulls did not.', 4 ),
				array( 'Sketchbooks from the Lisbon Trip', 'Tram tickets, tile patterns, and too many drawings of stairs.', 'field-trips', 'Lisbon is built on hills, and apparently so is our sketchbook. Nearly every page has a staircase on it.', 8 ),
				array( 'Inside the New Studio, Before the Paint Dried', 'A look around the room where the next year of work will happen.', 'studio-life', 'The new studio has one long table, two big windows, and a radiator that sings in the afternoon. Here it is before we filled it with clutter.', 9 ),
				array( 'Contact Sheet: Rainy Street Portraits', 'Strangers, umbrellas, and a borrowed 50mm lens.', 'photography', 'Rain makes people generous. Everyone who stopped under the awning said yes to a portrait, and nobody asked why.', 6 ),
				array( 'Museum Notes: The Modernist Poster Hall', 'Flat colour, bold type, and the posters we wish we had made.', 'field-trips', 'The poster hall is the quietest room in the museum and the loudest on the walls. We spent the whole afternoon there.', 4 ),
				array( 'Moodboard for a Quiet Brand Refresh', 'The textures, swatches, and photos behind our new look.', 'design-notes', 'Before we touched a colour value, we pinned up every photo that felt like the studio. These are the ones that stayed on the wall.', 8 ),
				array( 'Film Stocks Compared on a Single Afternoon', 'Same street, same light, four very different rolls.', 'photography', 'We loaded four cameras with four stocks and walked the same block twice. The differences were bigger than we expected.', 3 ),
				array( 'Desk Setups from Our Readers', 'You sent in photos of where you work. Here are our favourites.', 'studio-life', 'We asked for desk photos and got more than two hundred. Plants won, followed closely by cats and very old keyboards.', 8 ),
				array( 'Walking the Old Harbour at Dusk', 'A short loop, a long exposure, and a lot of gulls.', 'field-trips', 'The harbour loop takes forty minutes if you do not stop. We stopped every few metres and it took three hours.', 9 ),
				array( 'Textures Found on a Single City Block', 'Peeling paint, rusted gates, and the patterns hiding in plain sight.', 'photography', 'One block, one lens, one rule: shoot only surfaces. It turned into the most colourful walk of the year.', 4 ),
			),
			'code'     => array(
				array( 'A Tiny JavaScript Helper for Reading Time', 'Estimate minutes-to-read in twelve lines, with no dependencies.', 'code-tools', 'Reading-time estimates are simple arithmetic dressed up as a feature. Here is the whole thing, small enough to paste anywhere.', 'js' ),
				array( 'Lazy-Loading Images Without a Library', 'Native loading hints, a sizes attribute, and one fallback.', 'web-performance', 'Browsers have supported native lazy-loading for years. Most of the work now is telling them the right size to fetch.', 'html' ),
				array( 'Writing a Clean WordPress Shortcode', 'Attributes, escaping, and output buffering done the boring way.', 'code-tools', 'Shortcodes are old, but they are still the simplest way to give writers a reusable block in the classic editor.', 'php' ),
				array( 'Fluid Type with CSS clamp()', 'One line of CSS replaces a stack of media queries.', 'typography', 'We used to ship five breakpoints for heading sizes. Now we ship one declaration and a comment explaining the maths.', 'css' ),
				array( 'Measuring Largest Contentful Paint in the Field', 'A PerformanceObserver snippet you can paste into any page.', 'web-performance', 'Lab scores are a guess. Field data is the truth, and collecting it takes fewer lines than you might think.', 'js2' ),
				array( 'Shell Aliases That Save Us an Hour a Week', 'Git, rsync, and image tools, shortened to a few keystrokes.', 'code-tools', 'None of these aliases is clever. Together they remove a surprising amount of typing from an ordinary week.', 'bash' ),
				array( 'Caching Expensive Queries the Simple Way', 'A read-through cache pattern that fits in one function.', 'web-performance', 'Most caching bugs come from invalidation. This pattern keeps invalidation in one place so it is hard to get wrong.', 'php2' ),
				array( 'Parsing Markdown Front Matter in Python', 'Split, parse, and validate the YAML block at the top of a file.', 'code-tools', 'Our notes live in Markdown files with a little YAML on top. This script is how we turn them into something searchable.', 'python' ),
				array( 'A Small Go Server for Static Previews', 'Serve a folder, add caching headers, and ship a single binary.', 'code-tools', 'We wanted a preview server that anyone in the studio could run without installing anything. Go made that easy.', 'go' ),
				array( 'Finding Slow Pages with a Single SQL Query', 'Group request logs by path and sort by the ninety-fifth percentile.', 'web-performance', 'Averages hide slow pages. Percentiles find them, and one query over the request log is enough to start.', 'sql' ),
			),
			'video'    => array(
				array( 'Why Big Buck Bunny Still Holds Up', 'An open movie from 2008 that remains a masterclass in comic timing.', 'film-motion', 'Big Buck Bunny is older than most of the software we use daily, and it is still funnier than most things released this year.', 'https://www.youtube.com/watch?v=aqz-KE-bpKQ' ),
				array( 'Watching the Sintel Trailer Frame by Frame', 'What ninety seconds of a trailer can teach about pacing.', 'film-motion', 'A trailer has to promise a story without telling it. We stepped through Sintel’s one frame at a time to see how.', 'https://media.w3.org/2010/05/sintel/trailer.mp4' ),
				array( 'Tears of Steel and the Art of the Composite', 'Live action, green screen, and a lot of open-source compositing.', 'film-motion', 'Tears of Steel was shot in Amsterdam and finished entirely in open-source tools. The seams are almost impossible to find.', 'https://www.youtube.com/watch?v=R6MlUcmOul8' ),
				array( 'A Flower in Slow Motion', 'Eight seconds of CC0 footage and why we keep rewatching it.', 'film-motion', 'This short clip is in the public domain and we use it to test every video player we build. It has become a studio favourite.', 'https://interactive-examples.mdn.mozilla.net/media/cc0-videos/flower.mp4' ),
				array( 'Spring: Colour Script to Final Frame', 'How a colour script guides every shot of a short film.', 'film-motion', 'Spring moves from cold greys to warm greens, and every shot knows where it sits on that journey.', 'https://www.youtube.com/watch?v=WhWc3b3KhnY' ),
				array( 'The Bunny Trailer as a Lesson in Editing', 'Cut on action, hold on reaction, and never explain the joke.', 'film-motion', 'Thirty-two seconds, eleven cuts, and not one of them wasted. We use this trailer in every editing workshop.', 'https://media.w3.org/2010/05/bunny/trailer.mp4' ),
				array( 'Caminandes and the Economy of a Gag', 'A llama, a fence, and three minutes of perfect escalation.', 'film-motion', 'Caminandes builds one joke and then raises the stakes every thirty seconds. It is a tiny lesson in comic structure.', 'https://www.youtube.com/watch?v=SkVqJ1SGeL0' ),
				array( 'Sintel in Full Resolution, Revisited', 'Returning to the Durian project’s trailer at 480p on a big screen.', 'film-motion', 'We projected the Sintel trailer onto the studio wall and noticed details we had missed on every laptop viewing.', 'https://download.blender.org/durian/trailer/sintel_trailer-480p.mp4' ),
				array( 'Agent 327 and Storyboarding for Action', 'Studying how a chase sequence is planned before a frame is rendered.', 'film-motion', 'Agent 327’s barbershop fight looks chaotic, but every beat was planned on paper first. Here is how we read it.', 'https://www.youtube.com/watch?v=mN0zPOpADL4' ),
				array( 'Sintel, the Full Short, on a Rainy Sunday', 'Fifteen minutes of dragons, loss, and remarkable open-source craft.', 'film-motion', 'Some films are best watched with the lights off and the rain on the window. Sintel is one of them.', 'https://www.youtube.com/watch?v=eRsGyueVLvQ' ),
			),
			'image'    => array(
				array( 'The Serif That Made Us Slow Down', 'Why a single typeface change doubled the time readers spent on a page.', 'typography', 'We swapped our body font on a Tuesday and by Friday readers were staying twice as long. The typeface was not the only reason, but it helped.', 'landscape' ),
				array( 'Designing Around a Single Photograph', 'Letting one strong image set the palette, grid, and tone.', 'design-notes', 'Sometimes the brief is one photograph and the instruction “make it feel like this”. That is a better brief than it sounds.', 'portrait' ),
				array( 'The Window Light Portrait', 'No flash, no reflector, just a north-facing window and patience.', 'photography', 'North light is soft, even, and free. All it asks is that you wait for the clouds to cooperate.', 'portrait' ),
				array( 'Kerning Pairs We Fix on Every Project', 'The awkward letter combinations that always need a nudge.', 'typography', 'Some pairs are always trouble: AV, To, and the quiet menace of rn. We keep a list and check it on every project.', 'landscape' ),
				array( 'On Keeping a Commonplace Book', 'A notebook of borrowed sentences is the best writing teacher we know.', 'essays', 'Copying a good sentence by hand is the slowest way to read it, and the best way to understand how it works.', 'landscape' ),
				array( 'Colour Palettes Pulled from Old Book Covers', 'Faded cloth, foil stamps, and colours that only improve with age.', 'design-notes', 'The second-hand bookshop down the road is our favourite colour reference. Nothing there is quite the colour it used to be.', 'portrait' ),
				array( 'Variable Fonts in Practice', 'One file, many weights, and a smaller page than you would expect.', 'typography', 'We replaced six font files with one variable font and saved a third of our font weight. The headings got better too.', 'landscape' ),
				array( 'Shooting Architecture at Blue Hour', 'Twenty minutes of balanced light and how not to waste them.', 'photography', 'Blue hour is short and unforgiving. Arrive early, set up twice, and be ready when the street lights come on.', 'landscape' ),
				array( 'White Space Is Not Empty Space', 'Margins do the quiet work that makes a layout feel calm.', 'design-notes', 'Clients sometimes ask us to fill the gaps. We try to explain that the gaps are doing most of the work.', 'portrait' ),
				array( 'The Tools on Our Desk This Year', 'Pens, notebooks, and one keyboard we refuse to replace.', 'studio-life', 'Every January we photograph the desk and write down what earned its place. This year the list was shorter than ever.', 'landscape' ),
			),
		);
	}

	/**
	 * Spec for post index $i: kind, ordinal, and data row.
	 */
	private function post_spec( int $i ): array {
		$kind = self::KINDS[ $i % count( self::KINDS ) ];
		$ord  = intdiv( $i, count( self::KINDS ) );
		$defs = $this->post_defs();
		$row  = $defs[ $kind ][ $ord ];

		return array(
			'index'     => $i,
			'kind'      => $kind,
			'ord'       => $ord,
			'title'     => $row[0],
			'excerpt'   => $row[1],
			'cat'       => $row[2],
			'lede'      => $row[3],
			'extra'     => $row[4],
			'slug'      => sanitize_title( $row[0] ),
			'has_thumb' => ! ( 'standard' === $kind && 2 === $ord % 4 ),
			'modified'  => 1 === $i % 4,
		);
	}

	/**
	 * Preferred authors per kind.
	 */
	private function author_for( array $spec ): int {
		$map = array(
			'standard' => array( 'ines', 'owen' ),
			'gallery'  => array( 'june', 'june', 'owen' ),
			'code'     => array( 'theo' ),
			'video'    => array( 'sana' ),
			'image'    => array( 'felix', 'june', 'owen' ),
		);
		$key = $map[ $spec['kind'] ][ $this->rand( 0, count( $map[ $spec['kind'] ] ) - 1 ) ];
		if ( 'standard' === $spec['kind'] && is_string( $spec['extra'] ) ) {
			$key = $spec['extra'];
		}
		return (int) ( $this->made['users'][ $key ] ?? get_current_user_id() );
	}

	/**
	 * Create the demo posts.
	 */
	private function create_posts(): void {
		$count    = (int) $this->opts['count'];
		$progress = WP_CLI\Utils\make_progress_bar( 'Creating posts', $count );

		for ( $i = 0; $i < $count; $i++ ) {
			$spec = $this->post_spec( $i );
			$this->seed( 'post', $i );

			if ( 0 === $i % 3 ) {
				$offset = $this->rand( 0, 6 ) * DAY_IN_SECONDS + $this->rand( 1800, DAY_IN_SECONDS - 1 );
			} else {
				$offset = $this->rand( 8, 1460 ) * DAY_IN_SECONDS + $this->rand( 1800, DAY_IN_SECONDS - 1 );
			}
			$ts  = $this->anchor - $offset;
			$gmt = gmdate( 'Y-m-d H:i:s', $ts );

			$author  = $this->author_for( $spec );
			$tags    = $this->pick_tags( $spec );
			$cats    = array( $this->made['cats'][ $spec['cat'] ] ?? 0 );
			$related = $this->related_categories();
			if ( 0 === $this->rand( 0, 3 ) ) {
				$cats[] = $this->made['cats'][ $related[ $spec['cat'] ] ] ?? 0;
			}
			$cats = array_values( array_unique( array_filter( $cats ) ) );

			$content = $this->build_body( $spec, array() );

			$id = wp_insert_post(
				array(
					'post_type'      => 'post',
					'post_status'    => 'publish',
					'post_title'     => $spec['title'],
					'post_name'      => $spec['slug'],
					'post_excerpt'   => $spec['excerpt'],
					'post_content'   => wp_slash( $content ),
					'post_author'    => $author,
					'post_date'      => get_date_from_gmt( $gmt ),
					'post_date_gmt'  => $gmt,
					'comment_status' => 'open',
					'ping_status'    => 'closed',
					'post_category'  => $cats,
				),
				true
			);

			if ( is_wp_error( $id ) ) {
				WP_CLI::warning( "Post {$i}: " . $id->get_error_message() );
				$progress->tick();
				continue;
			}

			update_post_meta( $id, self::FLAG, 'post:' . $i );
			wp_set_object_terms( $id, $tags, 'post_tag' );

			$this->made['posts'][ $i ] = array(
				'id'   => (int) $id,
				'ts'   => $ts,
				'spec' => $spec,
			);
			++$this->stats['posts'];
			$progress->tick();
		}

		$progress->finish();
	}

	/**
	 * Closest neighbour of each category, for secondary categories and tags.
	 */
	private function related_categories(): array {
		return array(
			'writing-craft'   => 'essays',
			'design-notes'    => 'typography',
			'code-tools'      => 'web-performance',
			'photography'     => 'field-trips',
			'typography'      => 'design-notes',
			'web-performance' => 'code-tools',
			'film-motion'     => 'interviews',
			'field-trips'     => 'photography',
			'reading-list'    => 'writing-craft',
			'interviews'      => 'studio-life',
			'studio-life'     => 'design-notes',
			'essays'          => 'writing-craft',
		);
	}

	/**
	 * Pick 2-5 tag IDs from the post's category group and its neighbour.
	 */
	private function pick_tags( array $spec ): array {
		$all   = $this->tags();
		$group = array_keys( $all[ $spec['cat'] ] );
		$want  = $this->rand( 2, 5 );
		$pool  = array();

		$start = $this->rand( 0, count( $group ) - 1 );
		$first = min( $want, 3 );
		for ( $k = 0; $k < $first; $k++ ) {
			$pool[] = $group[ ( $start + $k ) % count( $group ) ];
		}

		$related = $this->related_categories();
		$near    = array_keys( $all[ $related[ $spec['cat'] ] ] );
		$offset  = $this->rand( 0, count( $near ) - 1 );
		$extra   = $want - count( $pool );
		for ( $k = 0; $k < $extra; $k++ ) {
			$pool[] = $near[ ( $offset + $k ) % count( $near ) ];
		}

		$ids = array();
		foreach ( $pool as $slug ) {
			if ( isset( $this->made['tags'][ $slug ] ) ) {
				$ids[] = (int) $this->made['tags'][ $slug ];
			}
		}
		return $ids;
	}

	/**
	 * Shared paragraphs for longer bodies.
	 */
	private function paragraphs(): array {
		return array(
			'We keep a running document of things that went wrong on past projects. It is not a list of failures so much as a list of warnings, and we read it before every kickoff.',
			'The first version of anything is a question, not an answer. Treating it that way makes feedback easier to give and much easier to hear.',
			'Constraints are underrated. A fixed word count, a single typeface, or a two-colour palette forces decisions that an open brief lets you postpone forever.',
			'Most of the improvement in a draft comes from cutting. We aim to remove a fifth of every piece on the second pass, and the reader never misses it.',
			'Reading work aloud is the cheapest editing tool there is. Your ear catches rhythm problems that your eye skips over, especially in long sentences.',
			'We try to write for one specific reader. When a paragraph confuses that imaginary person, it usually confuses everyone else too.',
			'Good tools disappear. The ones we keep are the ones we stop noticing, because they do exactly what we expect every single time.',
			'Deadlines help, but only when they are real. A deadline that everyone knows will slip is just a date on a calendar.',
			'Taking notes by hand is slower, and that is the point. The friction forces you to decide what matters before you write it down.',
			'Every studio accumulates habits it never chose. Once a year we list them and ask whether each one still earns its place.',
			'Small improvements compound. A page that loads a little faster, a heading that reads a little clearer, and a form with one fewer field all add up.',
			'Feedback lands better when it describes the effect rather than the fix. “I lost track here” is more useful than “move this paragraph”.',
			'We schedule unstructured time on purpose. Some of our best ideas started as an afternoon with no plan and a stack of old magazines.',
			'The finished piece rarely looks like the plan. That is fine; the plan was only there to get us started.',
		);
	}

	/**
	 * Section headings for longer bodies.
	 */
	private function headings(): array {
		return array( 'Where it starts', 'What we changed', 'The part nobody mentions', 'A few practical notes', 'What we would do again', 'Why it matters' );
	}

	/**
	 * List blocks for standard posts.
	 */
	private function lists(): array {
		return array(
			array( 'Write the ending before the middle', 'Cut the first paragraph and see if anything is lost', 'Read it aloud once, slowly', 'Sleep on it before you publish' ),
			array( 'One idea per paragraph', 'One job per sentence', 'Concrete nouns over abstract ones', 'Verbs that move' ),
			array( 'A notebook that fits in a coat pocket', 'A pencil that is already sharp', 'An hour with the door closed', 'A reader you trust' ),
			array( 'Start with the problem, not the tool', 'Test with real content, never lorem ipsum', 'Show work early and often', 'Keep the version that failed' ),
		);
	}

	/**
	 * Quotes with real citations.
	 */
	private function quotes(): array {
		return array(
			array( 'Omit needless words.', 'William Strunk Jr., The Elements of Style' ),
			array( 'The details are not the details. They make the design.', 'Charles Eames' ),
			array( 'Good design is as little design as possible.', 'Dieter Rams' ),
			array( 'Programs must be written for people to read, and only incidentally for machines to execute.', 'Harold Abelson, Structure and Interpretation of Computer Programs' ),
			array( 'Typography exists to honor content.', 'Robert Bringhurst, The Elements of Typographic Style' ),
			array( 'The camera is an instrument that teaches people how to see without a camera.', 'Dorothea Lange' ),
			array( 'Premature optimization is the root of all evil.', 'Donald Knuth, Structured Programming with go to Statements' ),
		);
	}

	/**
	 * A few seeded filler paragraphs.
	 */
	private function filler( int $min, int $max ): string {
		$pool = $this->paragraphs();
		$size = count( $pool );
		$n    = $this->rand( $min, $max );
		$out  = '';
		$used = array();
		for ( $k = 0; $k < $n; $k++ ) {
			$pick = $this->rand( 0, $size - 1 );
			while ( in_array( $pick, $used, true ) ) {
				++$pick;
				if ( $pick >= $size ) {
					$pick = 0;
				}
			}
			$used[] = $pick;
			$out   .= '<p>' . $pool[ $pick ] . "</p>\n\n";
		}
		return $out;
	}

	/**
	 * Build classic-editor HTML for a post. $media holds attachment data.
	 */
	private function build_body( array $spec, array $media ): string {
		$this->seed( 'body', $spec['index'] );
		$lede = '<p>' . $spec['lede'] . "</p>\n\n";

		switch ( $spec['kind'] ) {
			case 'gallery':
				$count = (int) $spec['extra'];
				$attrs = array();
				if ( 3 === $count || 6 === $count ) {
					$attrs[] = 'columns="3"';
				}
				if ( 1 === $spec['ord'] % 3 ) {
					$attrs[] = 'eyebrow="Contact sheet"';
					$attrs[] = 'heading="Selected frames"';
				}
				$shortcode = '[gallery' . ( $attrs ? ' ' . implode( ' ', $attrs ) : '' ) . ']';
				return $lede . $this->filler( 1, 2 ) . $shortcode . "\n\n<p>Every frame here was shot on the day and printed without retouching. Click any photo to see it at full size.</p>";

			case 'code':
				return $lede . $this->filler( 1, 2 ) . $this->code_block( (string) $spec['extra'], $spec['ord'] ) . "\n\n" . $this->filler( 1, 3 );

			case 'video':
				$url = (string) $spec['extra'];
				if ( false !== strpos( $url, 'youtube.com' ) ) {
					$embed = $url;
				} else {
					$poster = isset( $media['poster'] ) ? ' poster="' . esc_url( $media['poster'] ) . '"' : '';
					$embed  = '[video src="' . esc_url( $url ) . '"' . $poster . ' preload="metadata"][/video]';
				}
				return $lede . $embed . "\n\n<h2>What to watch for</h2>\n\n" . $this->filler( 2, 4 ) . '<p>The film is released under a Creative Commons licence, so you can download it, study it, and share it freely.</p>';

			case 'image':
				$figure = '';
				if ( ! empty( $media['inline'] ) ) {
					list( $att_id, $width, $caption ) = $media['inline'];
					$src                              = wp_get_attachment_image_src( $att_id, 'large' );
					$img                              = sprintf(
						'<img class="size-large wp-image-%1$d" src="%2$s" alt="%3$s" width="%4$d" height="%5$d" />',
						$att_id,
						esc_url( $src ? $src[0] : '' ),
						esc_attr( (string) get_post_meta( $att_id, '_wp_attachment_image_alt', true ) ),
						$src ? (int) $src[1] : 0,
						$src ? (int) $src[2] : 0
					);
					$figure                           = '[caption id="attachment_' . $att_id . '" align="aligncenter" width="' . (int) $width . '"]' . $img . ' ' . $caption . "[/caption]\n\n";
				}
				return $lede . $figure . $this->filler( 2, 5 );

			default:
				$heads  = $this->headings();
				$lists  = $this->lists();
				$quotes = $this->quotes();
				$quote  = $quotes[ $this->rand( 0, count( $quotes ) - 1 ) ];
				$list   = $lists[ $this->rand( 0, count( $lists ) - 1 ) ];
				$body   = $lede . $this->filler( 1, 3 );
				$body  .= '<h2>' . $heads[ $this->rand( 0, count( $heads ) - 1 ) ] . "</h2>\n\n";
				$body  .= $this->filler( 1, 4 );
				$body  .= '<ul><li>' . implode( '</li><li>', $list ) . "</li></ul>\n\n";
				$body  .= '<blockquote><p>' . $quote[0] . '</p><cite>' . $quote[1] . "</cite></blockquote>\n\n";
				$body  .= $this->filler( 1, 4 );
				return $body;
		}
	}

	/**
	 * Code samples for code posts.
	 */
	private function code_block( string $key, int $ord ): string {
		$samples = array(
			'js'     => array( 'js', 'reading-time.js', 'JavaScript', 'fa-js', "export function readingTime(text, wpm = 200) {\n  const words = text\n    .replace(/<[^>]+>/g, ' ')\n    .trim()\n    .split(/\\s+/)\n    .filter(Boolean).length;\n  return Math.max(1, Math.ceil(words / wpm));\n}\n\nconst minutes = readingTime(document.querySelector('article').innerHTML);\nconsole.log(`\${minutes} min read`);" ),
			'html'   => array( 'html', 'figure.html', 'HTML', 'fa-html5', "<img\n  src=\"photo-800.jpg\"\n  srcset=\"photo-400.jpg 400w, photo-800.jpg 800w, photo-1600.jpg 1600w\"\n  sizes=\"(min-width: 768px) 720px, 100vw\"\n  width=\"800\" height=\"500\"\n  loading=\"lazy\"\n  decoding=\"async\"\n  alt=\"Morning light on the harbour wall\">" ),
			'php'    => array( 'php', 'shortcode-note.php', 'PHP', 'fa-php', "function quill_note_shortcode( \$atts, \$content = '' ) {\n\t\$atts = shortcode_atts( array( 'type' => 'info' ), \$atts, 'note' );\n\n\tob_start();\n\t?>\n\t<aside class=\"note note--<?php echo esc_attr( \$atts['type'] ); ?>\">\n\t\t<?php echo wp_kses_post( \$content ); ?>\n\t</aside>\n\t<?php\n\treturn ob_get_clean();\n}\nadd_shortcode( 'note', 'quill_note_shortcode' );" ),
			'css'    => array( 'css', 'fluid-type.css', 'CSS', 'fa-css3-alt', ":root {\n  --step-0: clamp(1rem, 0.9rem + 0.5vw, 1.25rem);\n  --step-3: clamp(1.75rem, 1.2rem + 2.5vw, 3.25rem);\n}\n\nbody { font-size: var(--step-0); }\nh1   { font-size: var(--step-3); line-height: 1.05; }" ),
			'js2'    => array( 'js', 'lcp.js', 'JavaScript', 'fa-js', "new PerformanceObserver((list) => {\n  const entries = list.getEntries();\n  const last = entries[entries.length - 1];\n  navigator.sendBeacon('/rum', JSON.stringify({\n    metric: 'LCP',\n    value: Math.round(last.startTime),\n    element: last.element?.tagName,\n  }));\n}).observe({ type: 'largest-contentful-paint', buffered: true });" ),
			'bash'   => array( 'bash', '.aliases', 'Bash', 'fa-linux', "alias gs='git status -sb'\nalias gl='git log --oneline --graph -20'\nalias sync-site='rsync -avz --delete public/ studio:/var/www/site/'\nalias webp='for f in *.jpg; do cwebp -q 80 \"\$f\" -o \"\${f%.jpg}.webp\"; done'" ),
			'php2'   => array( 'php', 'remember.php', 'PHP', 'fa-php', "function quill_remember( string \$key, callable \$producer, int \$ttl = HOUR_IN_SECONDS ) {\n\t\$value = wp_cache_get( \$key, 'quill' );\n\tif ( false !== \$value ) {\n\t\treturn \$value;\n\t}\n\t\$value = \$producer();\n\twp_cache_set( \$key, \$value, 'quill', \$ttl );\n\treturn \$value;\n}" ),
			'python' => array( 'python', 'front_matter.py', 'Python', 'fa-python', "import yaml\nfrom pathlib import Path\n\ndef read_note(path: Path) -> tuple[dict, str]:\n    text = path.read_text(encoding=\"utf-8\")\n    if not text.startswith(\"---\\n\"):\n        return {}, text\n    _, meta, body = text.split(\"---\\n\", 2)\n    return yaml.safe_load(meta) or {}, body.strip()" ),
			'go'     => array( 'go', 'preview.go', 'Go', 'fa-golang', "package main\n\nimport (\n\t\"log\"\n\t\"net/http\"\n)\n\nfunc main() {\n\tfs := http.FileServer(http.Dir(\"./public\"))\n\thttp.Handle(\"/\", http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {\n\t\tw.Header().Set(\"Cache-Control\", \"public, max-age=60\")\n\t\tfs.ServeHTTP(w, r)\n\t}))\n\tlog.Fatal(http.ListenAndServe(\":8000\", nil))\n}" ),
			'sql'    => array( 'sql', 'slow-pages.sql', 'SQL', 'fa-database', "SELECT path,\n       COUNT(*) AS hits,\n       PERCENTILE_CONT(0.95) WITHIN GROUP (ORDER BY duration_ms) AS p95_ms\nFROM request_log\nWHERE logged_at > NOW() - INTERVAL '7 days'\nGROUP BY path\nHAVING COUNT(*) > 100\nORDER BY p95_ms DESC\nLIMIT 20;" ),
		);

		list( $lang, $title, $status_lang, $icon, $code ) = $samples[ $key ];

		$lines = substr_count( $code, "\n" ) + 1;
		$attrs = array( 'lang="' . $lang . '"', 'title="' . $title . '"' );
		if ( 0 === $ord % 2 ) {
			$attrs[] = 'status="true"';
			$attrs[] = 'status_lang="' . $status_lang . '"';
			$attrs[] = 'icon="' . $icon . '"';
			$attrs[] = 'meta="UTF-8 · LF · ' . $lines . ' lines"';
		}
		if ( 0 === $ord % 3 ) {
			$attrs[] = 'line_numbers="true"';
		}
		if ( 4 === $ord ) {
			$attrs[] = 'copy="false"';
		}

		return '[code_window ' . implode( ' ', $attrs ) . "]\n" . htmlspecialchars( $code, ENT_NOQUOTES, 'UTF-8' ) . "\n[/code_window]";
	}

	/**
	 * Download (or reuse) a picsum photo; returns the cached path or ''.
	 */
	private function fetch_image( string $seed, int $w, int $h, bool $unique = true ): array {
		$dir = trailingslashit( sys_get_temp_dir() ) . 'crumbs-demo-cache';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}

		$memo = $seed . '@' . $w . 'x' . $h;
		if ( isset( $this->resolved[ $memo ] ) ) {
			return $this->resolved[ $memo ];
		}

		for ( $attempt_seed = 0; $attempt_seed < 6; $attempt_seed++ ) {
			$try  = 0 === $attempt_seed ? $seed : $seed . '-' . chr( 97 + $attempt_seed );
			$file = $dir . '/' . $try . '-' . $w . 'x' . $h . '.jpg';

			if ( ! file_exists( $file ) || ! wp_getimagesize( $file ) ) {
				$ok = false;
				for ( $n = 0; $n < 3 && ! $ok; $n++ ) {
					$tmp = download_url( "https://picsum.photos/seed/{$try}/{$w}/{$h}.jpg", 60 );
					if ( is_wp_error( $tmp ) ) {
						continue;
					}
					if ( wp_getimagesize( $tmp ) && copy( $tmp, $file ) ) {
						$ok = true;
					}
					wp_delete_file( $tmp );
				}
				if ( ! $ok ) {
					WP_CLI::warning( "Download failed after 3 attempts: {$try} {$w}x{$h}" );
					++$this->stats['failed'];
					$this->resolved[ $memo ] = array();
					return array();
				}
			}

			$hash = md5_file( $file );
			if ( $unique && isset( $this->hashes[ $hash ] ) && $this->hashes[ $hash ] !== $memo ) {
				continue;
			}
			$this->hashes[ $hash ]   = $memo;
			$this->resolved[ $memo ] = array( $file, $try );
			return $this->resolved[ $memo ];
		}

		WP_CLI::warning( "Could not find a unique photo for {$seed}." );
		++$this->stats['failed'];
		$this->resolved[ $memo ] = array();
		return array();
	}

	/**
	 * Sideload a cached file as an attachment.
	 */
	private function sideload( array $cached, int $parent_id, string $title, string $caption, string $alt, int $order ): int {
		if ( empty( $cached ) ) {
			return 0;
		}
		list( $file, $seed ) = $cached;

		$tmp = wp_tempnam( $seed . '.jpg' );
		if ( ! $tmp || ! copy( $file, $tmp ) ) {
			return 0;
		}

		$id = media_handle_sideload(
			array(
				'name'     => $seed . '.jpg',
				'tmp_name' => $tmp,
			),
			$parent_id,
			$title,
			array(
				'post_title'   => $title,
				'post_excerpt' => $caption,
				'menu_order'   => $order,
			)
		);

		if ( is_wp_error( $id ) ) {
			wp_delete_file( $tmp );
			WP_CLI::warning( "Sideload failed for {$seed}: " . $id->get_error_message() );
			++$this->stats['failed'];
			return 0;
		}

		update_post_meta( $id, '_wp_attachment_image_alt', $alt );
		update_post_meta( $id, self::FLAG, 'media' );
		++$this->stats['images'];
		return (int) $id;
	}

	/**
	 * Gallery captions for the shared pool.
	 */
	private function gallery_pool(): array {
		return array(
			array( 'Harbour wall', 'Low tide along the harbour wall.' ),
			array( 'Morning fog', 'Fog lifting off the water just after sunrise.' ),
			array( 'Stairway', 'A narrow stairway between two painted houses.' ),
			array( 'Window seat', 'Afternoon light across a window seat.' ),
			array( 'Market stall', 'Crates of fruit stacked at the Saturday market.' ),
			array( 'Tile pattern', 'Hand-painted tiles on a shop front.' ),
			array( 'Dune grass', 'Dune grass bending in the wind.' ),
			array( 'Old gate', 'A rusted gate at the end of the lane.' ),
			array( 'Workbench', 'Tools laid out on the studio workbench.' ),
			array( 'Rooftops', 'Terracotta rooftops from the hill above town.' ),
			array( 'Night tram', 'The last tram of the evening.' ),
			array( 'Paper stack', 'A stack of test prints waiting to be sorted.' ),
		);
	}

	/**
	 * Download and attach all post media, then rewrite bodies that embed it.
	 */
	private function create_media(): void {
		$progress = WP_CLI\Utils\make_progress_bar( 'Sideloading media', count( $this->made['posts'] ) );
		$pool     = $this->gallery_pool();

		foreach ( $this->made['posts'] as $i => $post ) {
			$spec  = $post['spec'];
			$id    = $post['id'];
			$media = array();
			$this->seed( 'media', $i );

			if ( 'gallery' === $spec['kind'] ) {
				$count = (int) $spec['extra'];
				$first = 0;
				for ( $k = 0; $k < $count; $k++ ) {
					$p      = ( $spec['ord'] * 5 + $k ) % count( $pool );
					$cached = $this->fetch_image( 'crumbs-gal-' . $p, 1200, 900, true );
					$att    = $this->sideload( $cached, $id, $pool[ $p ][0], $pool[ $p ][1], $pool[ $p ][1], $k + 1 );
					if ( $att && ! $first ) {
						$first = $att;
					}
				}
				if ( $first ) {
					set_post_thumbnail( $id, $first );
				}
			} elseif ( $spec['has_thumb'] ) {
				$cached = $this->fetch_image( 'crumbs-feat-' . $i, 1200, 750 );
				$att    = $this->sideload( $cached, $id, $spec['title'], '', 'Cover photo for “' . $spec['title'] . '”', 0 );
				if ( $att ) {
					set_post_thumbnail( $id, $att );
					if ( 'video' === $spec['kind'] ) {
						$media['poster'] = (string) wp_get_attachment_image_url( $att, 'large' );
					}
				}
			}

			if ( 'image' === $spec['kind'] ) {
				$portrait = 'portrait' === $spec['extra'];
				$w        = $portrait ? 1000 : 1500;
				$h        = $portrait ? 1250 : 1000;
				$caption  = $portrait ? 'Shot vertically to keep the whole subject in frame.' : 'The full frame, uncropped, as it came off the scanner.';
				$cached   = $this->fetch_image( 'crumbs-inline-' . $i, $w, $h );
				$att      = $this->sideload( $cached, $id, $spec['title'] . ' (detail)', $caption, 'Illustration for “' . $spec['title'] . '”', 1 );
				if ( $att ) {
					$meta            = wp_get_attachment_image_src( $att, 'large' );
					$media['inline'] = array( $att, $meta ? (int) $meta[1] : 1024, $caption );
				}
			}

			if ( ! empty( $media ) ) {
				wp_update_post(
					array(
						'ID'           => $id,
						'post_content' => wp_slash( $this->build_body( $spec, $media ) ),
					)
				);
			}

			$progress->tick();
		}

		$progress->finish();
	}

	/**
	 * Counters, modified dates, and the theme's own precomputed caches.
	 */
	private function write_meta(): void {
		global $wpdb;

		foreach ( $this->made['posts'] as $i => $post ) {
			$id = $post['id'];
			$this->seed( 'counter', $i );

			$r     = $this->rand( 0, 1000 ) / 1000;
			$views = (int) round( 25 * pow( 480, $r ) );
			$likes = 0 === $this->rand( 0, 7 ) ? 0 : (int) round( $views * $this->rand( 10, 80 ) / 1000 );
			update_post_meta( $id, '_crumbs_view_count', $views );
			update_post_meta( $id, '_crumbs_like_count', $likes );

			$modified = $post['ts'];
			if ( $post['spec']['modified'] ) {
				$room = $this->anchor - $post['ts'];
				if ( $room > 3 * HOUR_IN_SECONDS ) {
					$modified = $post['ts'] + $this->rand( 2 * HOUR_IN_SECONDS, (int) min( $room, 40 * DAY_IN_SECONDS ) );
				}
			}
			$gmt = gmdate( 'Y-m-d H:i:s', $modified );
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- wp_update_post() always stamps the current time; demo dates must be anchored.
				$wpdb->posts,
				array(
					'post_modified'     => get_date_from_gmt( $gmt ),
					'post_modified_gmt' => $gmt,
				),
				array( 'ID' => $id )
			);
			clean_post_cache( $id );

			crumbs_precompute_post_caches( $id );
		}
	}

	/**
	 * Commenter names.
	 */
	private function commenters(): array {
		return array( 'Maya Lindqvist', 'Daniel Osei', 'Priya Raman', 'Tom Adeyemi', 'Clara Fontaine', 'Hugo Martens', 'Aiko Tanaka', 'Rafael Costa', 'Grace Whitfield', 'Nils Berg', 'Lena Novak', 'Sam Achebe', 'Elif Demir', 'Jonah Reyes', 'Wren Holloway', 'Kofi Mensah' );
	}

	/**
	 * Comment texts: top-level and replies.
	 */
	private function comment_texts(): array {
		return array(
			'top'     => array(
				'This is exactly the nudge I needed this week. Printing the checklist and taping it above my desk.',
				'I tried this on a client project last month and it saved us at least two review rounds.',
				'Lovely write-up. The part about reading aloud is so true; I catch half my mistakes that way.',
				'Do you have a recommendation for someone just starting out? Everything I find assumes years of experience.',
				'The photos in this one are gorgeous. What film were you shooting?',
				'Bookmarked. I keep coming back to your posts whenever I get stuck.',
				'I disagree slightly on the second point, but the rest is spot on. Constraints really do help.',
				'We adopted the no-email-before-ten rule after your last post. Our mornings are so much calmer.',
				'Thank you for including the code. I adapted it for our docs site in about ten minutes.',
				'Such a clear explanation. I finally understand why our pages felt sluggish on mobile.',
				'This made me dig out my old sketchbooks. Forgot how much I used to draw on trips.',
				'Would love a follow-up post on how you organise all of this afterwards.',
				'The quote at the end made my day. Sharing this with the whole team.',
				'Small typo in the third paragraph, but otherwise a perfect read with my morning coffee.',
				'I watched the film again after reading this and noticed so many details I had missed.',
				'Great list. Adding two of these to my reading pile right now.',
			),
			'replies' => array(
				'Thanks so much! Let us know how it goes.',
				'Good question. We will cover that in a follow-up soon.',
				'Agreed, that part surprised us too.',
				'Fair point. We went back and forth on that one in the studio.',
				'Glad it helped. The second pass is where it really clicks.',
				'Yes! Same experience here.',
				'Thanks for spotting that, fixed now.',
				'Portra 400 for most of them, and one roll of HP5 for the evening shots.',
			),
		);
	}

	/**
	 * Threaded comments on demo posts.
	 */
	private function create_comments(): void {
		$names = $this->commenters();
		$texts = $this->comment_texts();

		foreach ( $this->made['posts'] as $i => $post ) {
			$this->seed( 'comments', $i );
			$n = (int) min( 12, floor( pow( $this->rand( 0, 1000 ) / 1000, 1.4 ) * 13 ) );
			if ( $n < 1 ) {
				continue;
			}

			$span  = max( 120, $this->anchor - $post['ts'] - 60 );
			$times = array();
			for ( $k = 0; $k < $n; $k++ ) {
				$times[] = $post['ts'] + 60 + (int) floor( $span * pow( $this->rand( 1, 1000 ) / 1000, 2 ) );
			}
			sort( $times );

			$made   = array();
			$depths = array();
			$author = get_userdata( (int) get_post_field( 'post_author', $post['id'] ) );

			foreach ( $times as $k => $ts ) {
				$ts     = min( $ts, $this->anchor );
				$parent = 0;
				if ( $k > 0 && 0 === $this->rand( 0, 2 ) ) {
					$parent = $made[ $this->rand( 0, count( $made ) - 1 ) ];
					if ( $depths[ $parent ] >= 4 ) {
						$parent = 0;
					}
				}

				$by_author = $parent && $author && 0 === $this->rand( 0, 1 );
				if ( $by_author ) {
					$name    = $author->display_name;
					$email   = $author->user_email;
					$user_id = (int) $author->ID;
				} else {
					$name    = $names[ $this->rand( 0, count( $names ) - 1 ) ];
					$email   = sanitize_title( $name ) . '@example.com';
					$user_id = 0;
				}
				$pool = $parent ? $texts['replies'] : $texts['top'];
				$text = $pool[ $this->rand( 0, count( $pool ) - 1 ) ];
				$gmt  = gmdate( 'Y-m-d H:i:s', $ts );

				$cid = wp_insert_comment(
					array(
						'comment_post_ID'      => $post['id'],
						'comment_author'       => $name,
						'comment_author_email' => $email,
						'comment_author_url'   => '',
						'comment_content'      => $text,
						'comment_parent'       => $parent,
						'user_id'              => $user_id,
						'comment_date'         => get_date_from_gmt( $gmt ),
						'comment_date_gmt'     => $gmt,
						'comment_approved'     => 1,
						'comment_type'         => 'comment',
						'comment_agent'        => 'Crumbs demo importer',
						'comment_author_IP'    => '127.0.0.1',
					)
				);
				if ( ! $cid ) {
					continue;
				}
				add_comment_meta( $cid, self::FLAG, '1', true );
				$made[]         = (int) $cid;
				$depths[ $cid ] = $parent ? $depths[ $parent ] + 1 : 1;
				++$this->stats['comments'];
			}
		}
	}

	/**
	 * Build menus, assign empty locations, and fill the empty sidebar.
	 */
	private function create_menus_and_widgets(): void {
		$cat   = function ( string $slug ): array {
			return array( 'taxonomy', 'category', $this->made['cats'][ $slug ] ?? 0 );
		};
		$page  = function ( string $slug ): array {
			return array( 'post_type', 'page', $this->made['pages'][ $slug ] ?? 0 );
		};
		$link  = function ( string $url ): array {
			return array( 'custom', '', $url );
		};
		$menus = array(
			'primary'          => array(
				'Main navigation',
				array(
					array( 'Home', $link( home_url( '/' ) ), 'fa-house' ),
					array( 'Writing', $cat( 'writing-craft' ), '' ),
					array( 'Code', $cat( 'code-tools' ), '' ),
					array( 'Photography', $cat( 'photography' ), '' ),
					array( 'Essays', $cat( 'essays' ), 'fa-feather' ),
					array( 'About', $page( 'about' ), '' ),
				),
			),
			'sidebar-nav'      => array(
				'Quick links',
				array(
					array( 'Latest notes', $link( home_url( '/' ) ), 'fa-bolt' ),
					array( 'Film & Motion', $cat( 'film-motion' ), '' ),
					array( 'Typography', $cat( 'typography' ), '' ),
					array( 'Web Performance', $cat( 'web-performance' ), '' ),
					array( 'Reading List', $cat( 'reading-list' ), 'fa-book' ),
					array( 'Contact', $page( 'contact' ), '' ),
				),
			),
			'footer-explore'   => array(
				'Footer: Browse',
				array(
					array( 'Design Notes', $cat( 'design-notes' ), '' ),
					array( 'Typography', $cat( 'typography' ), '' ),
					array( 'Film & Motion', $cat( 'film-motion' ), '' ),
					array( 'Field Trips', $cat( 'field-trips' ), 'fa-map' ),
					array( 'Web Performance', $cat( 'web-performance' ), '' ),
				),
			),
			'footer-community' => array(
				'Footer: Around the studio',
				array(
					array( 'Interviews', $cat( 'interviews' ), '' ),
					array( 'Studio Life', $cat( 'studio-life' ), '' ),
					array( 'Reading List', $cat( 'reading-list' ), '' ),
					array( 'RSS feed', $link( get_feed_link() ), 'fa-rss' ),
				),
			),
			'footer-about'     => array(
				'Footer: The journal',
				array(
					array( 'About', $page( 'about' ), '' ),
					array( 'Contact', $page( 'contact' ), '' ),
					array( 'Privacy', $page( 'privacy' ), '' ),
				),
			),
		);

		$locations = get_theme_mod( 'nav_menu_locations', array() );
		if ( ! is_array( $locations ) ) {
			$locations = array();
		}

		foreach ( $menus as $location => list( $name, $items ) ) {
			if ( ! empty( $locations[ $location ] ) && wp_get_nav_menu_object( $locations[ $location ] ) ) {
				continue;
			}
			$menu_id = wp_create_nav_menu( $name );
			if ( is_wp_error( $menu_id ) ) {
				WP_CLI::warning( "Menu {$name}: " . $menu_id->get_error_message() );
				continue;
			}
			update_term_meta( $menu_id, self::FLAG, '1' );

			foreach ( $items as $pos => list( $title, $target, $icon ) ) {
				list( $type, $object, $ref ) = $target;
				$data                        = array(
					'menu-item-title'    => $title,
					'menu-item-status'   => 'publish',
					'menu-item-position' => $pos + 1,
					'menu-item-type'     => $type,
				);
				if ( 'custom' === $type ) {
					$data['menu-item-url'] = (string) $ref;
				} else {
					if ( ! $ref ) {
						continue;
					}
					$data['menu-item-object']    = $object;
					$data['menu-item-object-id'] = (int) $ref;
				}
				$item = wp_update_nav_menu_item( $menu_id, 0, $data );
				if ( is_wp_error( $item ) ) {
					continue;
				}
				update_post_meta( $item, self::FLAG, 'menu-item' );
				$icon = crumbs_sanitize_fa_icon( $icon );
				if ( '' !== $icon ) {
					update_post_meta( $item, '_crumbs_menu_icon', $icon );
				}
			}
			$locations[ $location ] = (int) $menu_id;
		}
		set_theme_mod( 'nav_menu_locations', $locations );

		$sidebars = get_option( 'sidebars_widgets', array() );
		if ( ! is_array( $sidebars ) ) {
			$sidebars = array();
		}
		if ( ! empty( $sidebars['crumbs-sidebar'] ) ) {
			return;
		}

		$widgets = array(
			'crumbs_categories'    => array(
				'title'          => 'Sections',
				'max_categories' => 12,
			),
			'crumbs_tag_cloud'     => array(
				'title'    => 'Popular tags',
				'max_tags' => 24,
			),
			'crumbs_random_posts'  => array(
				'title'          => 'From the archive',
				'count'          => 5,
				'show_thumbnail' => 1,
			),
			'crumbs_archive_years' => array(
				'title'     => 'By year',
				'item_icon' => 'fa-calendar-days',
			),
		);

		$factory = $GLOBALS['wp_widget_factory'] ?? null;
		$placed  = array();
		$ids     = array();
		foreach ( $widgets as $base => $instance ) {
			$widget = $factory ? $factory->get_widget_object( $base ) : null;
			if ( $widget ) {
				$instance = $widget->update( $instance, array() );
			}
			$option = get_option( 'widget_' . $base, array() );
			if ( ! is_array( $option ) ) {
				$option = array();
			}
			$numbers                = array_filter( array_keys( $option ), 'is_int' );
			$number                 = $numbers ? max( $numbers ) + 1 : 2;
			$option[ $number ]      = $instance;
			$option['_multiwidget'] = 1;
			update_option( 'widget_' . $base, $option );
			$ids[]           = $base . '-' . $number;
			$placed[ $base ] = $number;
		}
		$sidebars['crumbs-sidebar'] = $ids;
		update_option( 'sidebars_widgets', $sidebars );

		$this->set_state( array( 'widgets' => $placed ) );
	}

	/**
	 * Brand profile and per-section copy.
	 */
	private function brand(): array {
		$contact = isset( $this->made['pages']['contact'] ) ? get_permalink( $this->made['pages']['contact'] ) : home_url( '/' );
		return array(
			'identity' => array(
				'blogname'            => 'Quillwork',
				'blogdescription'     => 'A studio journal on writing, design, and code.',
				'crumbs_brand_letter' => 'Q',
				'crumbs_brand_text'   => 'Quillwork',
				'crumbs_tagline'      => 'Field notes on craft since 2019.',
			),
			'footer'   => array(
				'crumbs_footer_blurb'             => '<p>Quillwork is a small studio journal about <strong>writing, design, and code</strong>. New notes most weekdays; say hello on the <a href="' . esc_url( $contact ) . '">contact page</a>.</p>',
				'crumbs_footer_copyright'         => '© ' . gmdate( 'Y', $this->anchor ) . ' Quillwork Studio. All rights reserved.',
				'crumbs_footer_credit'            => 'Set in Fraunces and Geist · Made in Faketown',
				'crumbs_footer_heading_explore'   => 'Browse',
				'crumbs_footer_heading_community' => 'Around the studio',
				'crumbs_footer_heading_about'     => 'The journal',
			),
			'social'   => array(
				'crumbs_social_twitter'   => 'https://x.com/quillworkjournal',
				'crumbs_social_instagram' => 'https://www.instagram.com/quillworkjournal',
				'crumbs_social_dribbble'  => 'https://dribbble.com/quillworkjournal',
				'crumbs_social_github'    => 'https://github.com/quillworkjournal',
				'crumbs_social_rss'       => get_feed_link(),
			),
		);
	}

	/**
	 * Find a bold TrueType font for the generated logo.
	 */
	private function font(): string {
		$candidates = array(
			'/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
			'/usr/share/fonts/dejavu/DejaVuSans-Bold.ttf',
			'/usr/share/fonts/TTF/DejaVuSans-Bold.ttf',
			'/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
			'/Library/Fonts/Arial Bold.ttf',
			'/System/Library/Fonts/Supplemental/Arial Bold.ttf',
			'C:\\Windows\\Fonts\\arialbd.ttf',
		);
		foreach ( $candidates as $path ) {
			if ( is_readable( $path ) ) {
				return $path;
			}
		}
		return '';
	}

	/**
	 * Draw text lines centred on a solid square PNG and add it to the library.
	 */
	private function draw_png( string $name, int $size, array $lines, string $title ): int {
		if ( ! function_exists( 'imagecreatetruecolor' ) ) {
			WP_CLI::warning( 'GD is not available; skipping ' . $name );
			return 0;
		}
		$img  = imagecreatetruecolor( $size, $size );
		$bg   = imagecolorallocate( $img, 0x1f, 0x1f, 0x1f );
		$fg   = imagecolorallocate( $img, 0xff, 0xff, 0xff );
		$dot  = imagecolorallocate( $img, 0xff, 0x59, 0x59 );
		$font = $this->font();
		imagefilledrectangle( $img, 0, 0, $size, $size, $bg );

		if ( '' !== $font && function_exists( 'imagettftext' ) ) {
			$pt     = 1 === count( $lines ) ? $size * 0.5 : $size * 0.19;
			$line_h = $pt * 1.35;
			$top    = ( $size - $line_h * count( $lines ) ) / 2 + $pt;
			foreach ( $lines as $n => $text ) {
				$box = imagettfbbox( $pt, 0, $font, $text );
				$x   = ( $size - ( $box[2] - $box[0] ) ) / 2 - $box[0];
				$y   = 1 === count( $lines ) ? ( $size - ( $box[1] - $box[7] ) ) / 2 - $box[7] : $top + $n * $line_h;
				imagettftext( $img, $pt, 0, (int) $x, (int) $y, $fg, $font, $text );
			}
		} else {
			$small = imagecreatetruecolor( 64, 16 * count( $lines ) );
			imagefilledrectangle( $small, 0, 0, 64, 16 * count( $lines ), imagecolorallocate( $small, 0x1f, 0x1f, 0x1f ) );
			foreach ( $lines as $n => $text ) {
				imagestring( $small, 5, (int) ( ( 64 - 9 * strlen( $text ) ) / 2 ), 16 * $n, $text, imagecolorallocate( $small, 0xff, 0xff, 0xff ) );
			}
			imagecopyresampled( $img, $small, (int) ( $size * 0.1 ), (int) ( $size * 0.3 ), 0, 0, (int) ( $size * 0.8 ), (int) ( $size * 0.4 ), 64, 16 * count( $lines ) );
		}
		$r = (int) max( 3, $size * 0.06 );
		imagefilledellipse( $img, (int) ( $size - $r * 2 ), (int) ( $size - $r * 2 ), $r * 2, $r * 2, $dot );

		$tmp = wp_tempnam( $name . '.png' );
		imagepng( $img, $tmp );

		$id = media_handle_sideload(
			array(
				'name'     => $name . '.png',
				'tmp_name' => $tmp,
			),
			0,
			$title,
			array( 'post_title' => $title )
		);
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $tmp );
			WP_CLI::warning( "Could not add {$name}: " . $id->get_error_message() );
			return 0;
		}
		update_post_meta( $id, '_wp_attachment_image_alt', $title );
		update_post_meta( $id, self::FLAG, 'brand' );
		++$this->stats['images'];
		return (int) $id;
	}

	/**
	 * Every Customizer value this importer writes.
	 */
	private function customizer_values(): array {
		$brand  = $this->brand();
		$values = array_merge( $brand['identity'], $brand['footer'], $brand['social'] );
		$state  = $this->state();
		if ( ! empty( $state['logo'] ) ) {
			$values['custom_logo'] = (int) $state['logo'];
		}
		if ( ! empty( $state['icon'] ) ) {
			$values['site_icon'] = (int) $state['icon'];
		}
		$values['show_on_front'] = 'posts';
		return $values;
	}

	/**
	 * Write brand settings through the Customizer's own settings.
	 */
	private function apply_customizer(): void {
		$logo = $this->draw_png( 'quillwork-logo', 96, array( 'Quill', 'work' ), 'Quillwork logo' );
		$icon = $this->draw_png( 'quillwork-icon', 512, array( 'Q' ), 'Quillwork site icon' );
		$this->set_state(
			array(
				'logo' => $logo,
				'icon' => $icon,
			)
		);

		require_once ABSPATH . WPINC . '/class-wp-customize-manager.php';
		$GLOBALS['wp_customize'] = new WP_Customize_Manager(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Core reads the manager from this global.
		do_action( 'customize_register', $GLOBALS['wp_customize'] );

		$manager = $GLOBALS['wp_customize'];
		$missing = array();

		foreach ( $this->customizer_values() as $id => $value ) {
			$setting = $manager->get_setting( $id );
			if ( ! $setting ) {
				if ( 0 === strpos( $id, 'crumbs_' ) || 'custom_logo' === $id ) {
					set_theme_mod( $id, $value );
					$missing[] = $id;
				} else {
					update_option( $id, $value );
				}
				continue;
			}
			$manager->set_post_value( $id, $value );
			$setting->save();
		}

		do_action( 'customize_save_after', $manager );

		if ( $missing ) {
			WP_CLI::log( 'Written with set_theme_mod() (no registered setting): ' . implode( ', ', $missing ) );
		}
	}

	/**
	 * Refresh the theme's own caches.
	 */
	private function clear_caches(): void {
		foreach ( self::CACHE_GROUPS as $group ) {
			crumbs_bump_cache_group( $group );
		}
		if ( function_exists( 'crumbs_widget_cache_bust' ) ) {
			crumbs_widget_cache_bust();
		}
		if ( function_exists( 'crumbs_bust_nav_menu_cache' ) ) {
			crumbs_bust_nav_menu_cache();
		}
		foreach ( $this->made['posts'] as $post ) {
			crumbs_cache_delete( 'crumbs_word_count_' . $post['id'], 'crumbs' );
			crumbs_cache_delete( 'crumbs_schema_article_' . $post['id'], 'crumbs' );
		}
	}

	/**
	 * Delete every flagged item and restore settings.
	 */
	private function purge(): void {
		$state = $this->state();

		foreach ( $this->flagged_posts( -1, array( 'post' ) ) as $id ) {
			$this->delete_comments( $id );
			wp_delete_post( $id, true );
		}
		foreach ( $this->flagged_posts( -1, array( 'page', 'nav_menu_item' ) ) as $id ) {
			wp_delete_post( $id, true );
		}
		foreach ( $this->flagged_posts( -1, array( 'attachment' ) ) as $id ) {
			wp_delete_attachment( $id, true );
		}
		foreach ( $this->flagged_terms() as $term ) {
			if ( 'nav_menu' === $term->taxonomy ) {
				wp_delete_nav_menu( $term->term_id );
			} else {
				wp_delete_term( $term->term_id, $term->taxonomy );
			}
		}
		foreach ( $this->flagged_users() as $id ) {
			wp_delete_user( $id );
		}

		if ( ! empty( $state['widgets'] ) ) {
			foreach ( $state['widgets'] as $base => $number ) {
				$option = get_option( 'widget_' . $base );
				if ( is_array( $option ) && isset( $option[ $number ] ) ) {
					unset( $option[ $number ] );
					update_option( 'widget_' . $base, $option );
				}
			}
		}

		$this->restore_settings();
		$this->unschedule_cron( $state );

		delete_option( self::STATE );

		foreach ( self::CACHE_GROUPS as $group ) {
			crumbs_bump_cache_group( $group );
		}
	}

	/**
	 * Delete comments on a demo post.
	 */
	private function delete_comments( int $post_id ): void {
		$ids = get_comments(
			array(
				'post_id' => $post_id,
				'fields'  => 'ids',
				'status'  => 'all',
			)
		);
		foreach ( (array) $ids as $cid ) {
			wp_delete_comment( (int) $cid, true );
		}
	}

	/**
	 * Restore the settings backup exactly, then delete it.
	 */
	private function restore_settings(): void {
		$backup = get_option( self::BACKUP, false );
		if ( ! is_array( $backup ) ) {
			return;
		}

		$mods_key = 'theme_mods_' . get_stylesheet();
		$put      = static function ( string $key ) use ( $backup ): void {
			if ( ! isset( $backup[ $key ] ) ) {
				return;
			}
			if ( $backup[ $key ]['exists'] ) {
				update_option( $key, $backup[ $key ]['value'] );
			} else {
				delete_option( $key );
			}
		};

		$put( $mods_key );
		$put( 'site_logo' );
		$put( $mods_key );

		foreach ( array_keys( $backup ) as $key ) {
			if ( $mods_key === $key || 'site_logo' === $key ) {
				continue;
			}
			$put( $key );
		}

		delete_option( self::BACKUP );
	}

	/**
	 * Unschedule cron events the import introduced.
	 */
	private function unschedule_cron( array $state ): void {
		if ( ! isset( $state['cron'] ) || ! is_array( $state['cron'] ) ) {
			return;
		}
		$before = array_flip( $state['cron'] );
		foreach ( (array) _get_cron_array() as $timestamp => $events ) {
			foreach ( (array) $events as $hook => $instances ) {
				foreach ( (array) $instances as $sig => $event ) {
					if ( isset( $before[ $hook . '|' . $sig ] ) ) {
						continue;
					}
					$names_demo = false;
					foreach ( (array) ( $event['args'] ?? array() ) as $arg ) {
						if ( is_numeric( $arg ) && ! get_post( (int) $arg ) ) {
							$names_demo = true;
						}
					}
					if ( 0 === strpos( $hook, 'crumbs' ) || $names_demo ) {
						wp_unschedule_event( $timestamp, $hook, (array) ( $event['args'] ?? array() ) );
					}
				}
			}
		}
	}

	/**
	 * Record a verify failure.
	 */
	private function fail( string $where, string $what ): void {
		$this->problems[] = $where . ': ' . $what;
	}

	/**
	 * Check every demo item against the data model.
	 */
	private function verify(): void {
		$posts = array();
		foreach ( $this->flagged_posts( -1, array( 'post' ) ) as $id ) {
			$flag = (string) get_post_meta( $id, self::FLAG, true );
			if ( 0 === strpos( $flag, 'post:' ) ) {
				$posts[ (int) substr( $flag, 5 ) ] = $id;
			}
		}
		if ( empty( $posts ) ) {
			WP_CLI::error( 'No demo posts found.' );
		}
		ksort( $posts );

		foreach ( $posts as $i => $id ) {
			$this->verify_post( $i, $id );
		}
		$this->verify_terms();
		$this->verify_users();
		$this->verify_site();

		if ( $this->problems ) {
			foreach ( $this->problems as $problem ) {
				WP_CLI::log( '  - ' . $problem );
			}
			WP_CLI::error( sprintf( '%d problem(s) found.', count( $this->problems ) ) );
		}
		WP_CLI::success( sprintf( 'Verified %d posts, their media, meta, terms, users, menus, widgets, and settings.', count( $posts ) ) );
	}

	/**
	 * Verify one post.
	 */
	private function verify_post( int $i, int $id ): void {
		$spec  = $this->post_spec( $i );
		$post  = get_post( $id );
		$where = "post {$i} ({$spec['slug']})";

		if ( $post->post_name !== $spec['slug'] ) {
			$this->fail( $where, 'slug is ' . $post->post_name );
		}
		if ( '' === trim( $post->post_excerpt ) ) {
			$this->fail( $where, 'empty excerpt' );
		}
		if ( 'publish' !== $post->post_status ) {
			$this->fail( $where, 'not published' );
		}
		if ( strtotime( $post->post_date_gmt . ' UTC' ) > $this->anchor ) {
			$this->fail( $where, 'dated after the anchor' );
		}
		if ( $post->post_modified_gmt < $post->post_date_gmt ) {
			$this->fail( $where, 'modified before published' );
		}
		if ( ! get_user_meta( (int) $post->post_author, self::FLAG, true ) ) {
			$this->fail( $where, 'author is not a demo author' );
		}
		if ( false !== strpos( $post->post_content, '<!-- wp:' ) ) {
			$this->fail( $where, 'contains block markup' );
		}

		$cats = wp_get_post_categories( $id );
		if ( empty( $cats ) ) {
			$this->fail( $where, 'no category' );
		}
		$tags = wp_get_post_tags( $id, array( 'fields' => 'ids' ) );
		if ( count( $tags ) < 2 || count( $tags ) > 5 ) {
			$this->fail( $where, count( $tags ) . ' tags (want 2-5)' );
		}

		$thumb = (int) get_post_thumbnail_id( $id );
		if ( $spec['has_thumb'] && ( ! $thumb || ! wp_get_attachment_image_url( $thumb ) ) ) {
			$this->fail( $where, 'missing featured image' );
		}
		if ( ! $spec['has_thumb'] && $thumb ) {
			$this->fail( $where, 'has a featured image but should show the fallback' );
		}
		if ( $thumb && (int) get_post_field( 'post_parent', $thumb ) !== $id ) {
			$this->fail( $where, 'featured image not attached to the post' );
		}

		$content = $post->post_content;
		switch ( $spec['kind'] ) {
			case 'gallery':
				$kids = get_children(
					array(
						'post_parent'    => $id,
						'post_type'      => 'attachment',
						'post_mime_type' => 'image',
						'orderby'        => 'menu_order',
						'order'          => 'ASC',
					)
				);
				if ( ! has_shortcode( $content, 'gallery' ) ) {
					$this->fail( $where, 'no [gallery]' );
				}
				if ( count( $kids ) !== (int) $spec['extra'] ) {
					$this->fail( $where, count( $kids ) . ' gallery images (want ' . $spec['extra'] . ')' );
				}
				$order = array_map( 'intval', wp_list_pluck( $kids, 'menu_order' ) );
				if ( array_values( $order ) !== range( 1, count( $kids ) ) && $kids ) {
					$this->fail( $where, 'gallery menu_order is not 1..N' );
				}
				break;
			case 'code':
				if ( ! has_shortcode( $content, 'code_window' ) ) {
					$this->fail( $where, 'no [code_window]' );
				}
				if ( '1' !== (string) get_post_meta( $id, '_crumbs_needs_prism', true ) ) {
					$this->fail( $where, '_crumbs_needs_prism not 1' );
				}
				break;
			case 'video':
				if ( false === strpos( $content, (string) $spec['extra'] ) ) {
					$this->fail( $where, 'video source missing' );
				}
				if ( false === strpos( (string) $spec['extra'], 'youtube.com' ) && ! preg_match( '/\[video [^\]]*poster="https?:[^"]+"/', $content ) ) {
					$this->fail( $where, '[video] without poster' );
				}
				break;
			case 'image':
				if ( ! preg_match( '/\[caption id="attachment_(\d+)"/', $content, $m ) || (int) get_post_field( 'post_parent', (int) $m[1] ) !== $id ) {
					$this->fail( $where, 'inline captioned image missing or not attached' );
				}
				break;
			default:
				foreach ( array( '<h2>', '<ul>', '<blockquote>', '<cite>' ) as $tag ) {
					if ( false === strpos( $content, $tag ) ) {
						$this->fail( $where, "body lacks {$tag}" );
					}
				}
		}

		foreach ( get_children(
			array(
				'post_parent' => $id,
				'post_type'   => 'attachment',
			)
		) as $att ) {
			if ( '' === (string) get_post_meta( $att->ID, '_wp_attachment_image_alt', true ) ) {
				$this->fail( $where, "attachment {$att->ID} has no alt text" );
			}
			if ( ! get_post_meta( $att->ID, self::FLAG, true ) ) {
				$this->fail( $where, "attachment {$att->ID} is not flagged" );
			}
		}

		foreach ( array( '_crumbs_view_count', '_crumbs_like_count' ) as $key ) {
			$value = get_post_meta( $id, $key, true );
			if ( '' === $value || ! ctype_digit( (string) $value ) ) {
				$this->fail( $where, "{$key} is not a non-negative integer" );
			}
		}
		if ( (int) get_post_meta( $id, '_crumbs_word_count', true ) <= 0 ) {
			$this->fail( $where, '_crumbs_word_count not computed' );
		}
		$schema = get_post_meta( $id, '_crumbs_schema_article', true );
		if ( ! is_array( $schema ) || empty( $schema['headline'] ) ) {
			$this->fail( $where, '_crumbs_schema_article not computed' );
		} elseif ( $spec['has_thumb'] && empty( $schema['image'] ) ) {
			$this->fail( $where, 'schema has no image' );
		}

		$post_ts = strtotime( $post->post_date_gmt . ' UTC' );
		foreach ( get_comments( array( 'post_id' => $id ) ) as $comment ) {
			$ts = strtotime( $comment->comment_date_gmt . ' UTC' );
			if ( $ts <= $post_ts || $ts > $this->anchor ) {
				$this->fail( $where, "comment {$comment->comment_ID} dated outside post..anchor" );
			}
			if ( $comment->comment_parent ) {
				$parent = get_comment( $comment->comment_parent );
				if ( ! $parent || $comment->comment_date_gmt < $parent->comment_date_gmt ) {
					$this->fail( $where, "reply {$comment->comment_ID} precedes its parent" );
				}
			}
			if ( ! preg_match( '/@example\.com$/', $comment->comment_author_email ) ) {
				$this->fail( $where, "comment {$comment->comment_ID} email not @example.com" );
			}
		}
	}

	/**
	 * Verify categories and tags.
	 */
	private function verify_terms(): void {
		$defs = $this->categories();
		foreach ( $defs as $slug => list( $name, $desc, $icon ) ) {
			$term = get_term_by( 'slug', $slug, 'category' );
			if ( ! $term ) {
				$this->fail( "category {$slug}", 'missing' );
				continue;
			}
			$this->verify_icon( "category {$slug}", (int) $term->term_id, $icon );
			if ( '' === $term->description ) {
				$this->fail( "category {$slug}", 'no description' );
			}
		}
		foreach ( $this->tags() as $group ) {
			foreach ( $group as $slug => list( $name, $icon ) ) {
				$term = get_term_by( 'slug', $slug, 'post_tag' );
				if ( ! $term ) {
					$this->fail( "tag {$slug}", 'missing' );
					continue;
				}
				$this->verify_icon( "tag {$slug}", (int) $term->term_id, $icon );
			}
		}
	}

	/**
	 * Verify one term icon: set where planned, empty elsewhere.
	 */
	private function verify_icon( string $where, int $term_id, string $expected ): void {
		$stored = (string) get_term_meta( $term_id, 'crumbs_icon', true );
		if ( $stored !== $expected ) {
			$this->fail( $where, 'crumbs_icon is "' . $stored . '" (want "' . $expected . '")' );
		}
		if ( '' !== $stored && crumbs_sanitize_fa_icon( $stored ) !== $stored ) {
			$this->fail( $where, 'crumbs_icon is not a valid fa- class' );
		}
	}

	/**
	 * Verify demo authors.
	 */
	private function verify_users(): void {
		foreach ( $this->authors() as list( $login ) ) {
			$user = get_user_by( 'login', $login );
			if ( ! $user ) {
				$this->fail( "user {$login}", 'missing' );
				continue;
			}
			if ( '' === (string) $user->description ) {
				$this->fail( "user {$login}", 'no bio' );
			}
			if ( ! in_array( 'author', (array) $user->roles, true ) ) {
				$this->fail( "user {$login}", 'not an author' );
			}
		}
	}

	/**
	 * Verify pages, menus, widgets, and Customizer values.
	 */
	private function verify_site(): void {
		foreach ( array_keys( $this->page_defs() ) as $slug ) {
			$page = get_page_by_path( $slug );
			if ( ! $page || ! get_post_meta( $page->ID, self::FLAG, true ) ) {
				$this->fail( "page {$slug}", 'missing' );
			} elseif ( '' === $page->post_excerpt ) {
				$this->fail( "page {$slug}", 'no excerpt' );
			}
		}

		$locations = get_nav_menu_locations();
		foreach ( self::LOCATIONS as $location ) {
			$menu = $locations[ $location ] ?? 0;
			if ( ! $menu || ! wp_get_nav_menu_items( $menu ) ) {
				$this->fail( "menu location {$location}", 'empty' );
			}
		}

		$sidebars = get_option( 'sidebars_widgets', array() );
		$placed   = $sidebars['crumbs-sidebar'] ?? array();
		foreach ( self::WIDGET_BASES as $base ) {
			$found = false;
			foreach ( (array) $placed as $widget_id ) {
				if ( 0 === strpos( (string) $widget_id, $base . '-' ) ) {
					$found = true;
				}
			}
			if ( ! $found ) {
				$this->fail( 'sidebar crumbs-sidebar', "no {$base} widget" );
			}
		}

		$this->made['pages']['contact'] = (int) ( get_page_by_path( 'contact' )->ID ?? 0 );
		$state                          = $this->state();
		foreach ( $this->customizer_values() as $id => $expected ) {
			if ( in_array( $id, array( 'blogname', 'blogdescription', 'site_icon', 'show_on_front' ), true ) ) {
				$actual = get_option( $id );
			} else {
				$actual = get_theme_mod( $id );
			}
			if ( (string) $actual !== (string) $expected ) {
				$this->fail( "setting {$id}", 'is "' . wp_strip_all_tags( (string) $actual ) . '"' );
			}
		}
		foreach ( array( 'logo', 'icon' ) as $key ) {
			$att = (int) ( $state[ $key ] ?? 0 );
			if ( ! $att || 'image/png' !== get_post_mime_type( $att ) ) {
				$this->fail( "brand {$key}", 'missing PNG attachment' );
			}
		}
	}
}

Crumbs_Demo_Import::run( isset( $args ) && is_array( $args ) ? $args : array() );
