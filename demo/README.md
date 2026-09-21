# Crumbs: demo content

`demo/demo-import.php` fills an empty site with demo content for Crumbs: 50 posts (text, gallery, code, video, and image posts), 12 categories, 48 tags, 6 authors, threaded comments, pages, menus, sidebar widgets, and Customizer settings for the fictional "Quillwork" brand. Run it with WP-CLI from the WordPress root:

```bash
wp eval-file wp-content/themes/crumbs/demo/demo-import.php            # import (seed=1)
wp eval-file wp-content/themes/crumbs/demo/demo-import.php reset      # delete demo content, then import again
wp eval-file wp-content/themes/crumbs/demo/demo-import.php purge      # delete demo content and restore settings
wp eval-file wp-content/themes/crumbs/demo/demo-import.php verify     # check demo content without changing anything
```

Arguments:

- `count=N`: import only the first N posts (pages, menus, and settings are always created).
- `seed=N`: repeat the same dates, tags, counters, and comments for a given seed (default `1`).
- `no-comments`: skip comment generation.

Images come from picsum.photos and are cached in the system temp folder (`crumbs-demo-cache`), so later runs need no downloads. The importer refuses to run on multisite, and refuses to import over existing demo content unless you pass `reset` or `purge`.
