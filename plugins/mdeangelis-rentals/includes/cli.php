<?php
/**
 * WP-CLI commands.
 *
 *   wp mhs import --bundle=<path> [--dry-run] [--photos=6]
 *
 * Uses the same service class as the Settings → My Home importer page, so the
 * behaviour and the summary are identical.
 */

defined('ABSPATH') || exit;

if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI') && class_exists('WP_CLI_Command')) {

    /**
     * Import the My Home bundle from the command line.
     */
    final class MHS_Rentals_CLI_Command extends WP_CLI_Command
    {
        /**
         * Upsert rentals, pages and posts from a bundle directory.
         *
         * ## OPTIONS
         *
         * --bundle=<path>
         * : Bundle directory, absolute or relative to the WordPress root.
         *
         * [--dry-run]
         * : Report what would change without writing anything.
         *
         * [--photos=<number>]
         * : Maximum images to import per listing.
         * ---
         * default: 6
         * ---
         *
         * ## EXAMPLES
         *
         *     wp mhs import --bundle=wp-content/uploads/mhs-bundle --dry-run
         *     wp mhs import --bundle=wp-content/uploads/mhs-bundle --photos=4
         *
         * @param string[]              $args       Positional arguments (unused).
         * @param array<string, string> $assoc_args Associative arguments.
         */
        public function import(array $args, array $assoc_args): void
        {
            $bundle = isset($assoc_args['bundle']) ? (string) $assoc_args['bundle'] : '';

            if ($bundle === '') {
                WP_CLI::error('Missing --bundle=<path>.');
            }

            $dry_run = isset($assoc_args['dry-run']);
            $photos = isset($assoc_args['photos']) ? (int) $assoc_args['photos'] : 6;

            try {
                $summary = (new MHS_Rentals_Importer())->run([
                    'bundle' => $bundle,
                    'dry_run' => $dry_run,
                    'max_photos' => $photos,
                ]);
            } catch (RuntimeException $exception) {
                WP_CLI::error($exception->getMessage());
                return;
            }

            $rows = [];

            foreach ($summary['counts'] as $section => $counts) {
                $rows[] = [
                    'section' => $section,
                    'created' => $counts['created'] ?? '-',
                    'updated' => $counts['updated'] ?? '-',
                    'skipped' => $counts['skipped'] ?? '-',
                    'imported' => $counts['imported'] ?? '-',
                ];
            }

            $columns = ['section', 'created', 'updated', 'skipped', 'imported'];

            if (function_exists('WP_CLI\Utils\format_items')) {
                \WP_CLI\Utils\format_items('table', $rows, $columns);
            } else {
                foreach ($rows as $row) {
                    WP_CLI::log(implode(' | ', array_map('strval', $row)));
                }
            }

            foreach ($summary['errors'] as $error) {
                WP_CLI::warning((string) $error);
            }

            if ($dry_run) {
                WP_CLI::success(sprintf('Dry run complete for %s. Nothing was written.', $summary['bundle']));
                return;
            }

            WP_CLI::success(sprintf('Import complete for %s.', $summary['bundle']));
        }
    }

    WP_CLI::add_command('mhs', 'MHS_Rentals_CLI_Command');
}