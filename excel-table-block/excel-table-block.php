<?php
/**
 * Plugin Name: Excel Table Block
 * Description: Import Excel or CSV tables, edit them in WordPress, style them, and embed them with a shortcode.
 * Version: 1.0.0
 * Author: Codex
 * Text Domain: excel-table-block
 */

if (!defined('ABSPATH')) {
    exit;
}

final class Excel_Table_Block_Plugin
{
    private const POST_TYPE = 'etb_table';
    private const META_DATA = '_etb_table_data';
    private const META_STYLE = '_etb_table_style';
    private const NONCE_ACTION = 'etb_admin_action';
    private const NONCE_NAME = 'etb_nonce';

    public function __construct()
    {
        add_action('init', [$this, 'register_post_type']);
        add_action('admin_menu', [$this, 'register_admin_menu']);
        add_action('admin_post_etb_import_table', [$this, 'handle_import']);
        add_action('admin_post_etb_save_table', [$this, 'handle_save']);
        add_action('admin_post_etb_delete_table', [$this, 'handle_delete']);
        add_shortcode('excel_table', [$this, 'render_shortcode']);
        add_action('wp_enqueue_scripts', [$this, 'register_frontend_assets']);
    }

    public function register_post_type(): void
    {
        register_post_type(self::POST_TYPE, [
            'labels' => [
                'name' => __('Excel tables', 'excel-table-block'),
                'singular_name' => __('Excel table', 'excel-table-block'),
            ],
            'public' => false,
            'show_ui' => false,
            'supports' => ['title'],
            'capability_type' => 'post',
        ]);
    }

    public function register_admin_menu(): void
    {
        add_menu_page(
            __('Excel Tables', 'excel-table-block'),
            __('Excel Tables', 'excel-table-block'),
            'manage_options',
            'excel-table-block',
            [$this, 'render_admin_page'],
            'dashicons-editor-table',
            26
        );
    }

    public function register_frontend_assets(): void
    {
        wp_register_style('excel-table-block', false, [], '1.0.0');
        wp_add_inline_style('excel-table-block', $this->frontend_css());
    }

    public function render_admin_page(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'excel-table-block'));
        }

        $table_id = isset($_GET['table_id']) ? absint($_GET['table_id']) : 0;
        $notice = isset($_GET['etb_notice']) ? sanitize_key($_GET['etb_notice']) : '';

        echo '<div class="wrap etb-admin">';
        echo '<h1>' . esc_html__('Excel Tables', 'excel-table-block') . '</h1>';
        $this->admin_css();

        if ($notice) {
            $messages = [
                'imported' => __('Table imported.', 'excel-table-block'),
                'saved' => __('Table saved.', 'excel-table-block'),
                'deleted' => __('Table deleted.', 'excel-table-block'),
                'error' => __('The file could not be imported. Please try a CSV or XLSX file.', 'excel-table-block'),
            ];
            $class = $notice === 'error' ? 'notice-error' : 'notice-success';
            echo '<div class="notice ' . esc_attr($class) . ' is-dismissible"><p>' . esc_html($messages[$notice] ?? '') . '</p></div>';
        }

        $this->render_import_box();

        if ($table_id) {
            $this->render_editor($table_id);
        }

        $this->render_table_list();
        echo '</div>';
    }

    private function render_import_box(): void
    {
        echo '<div class="etb-panel">';
        echo '<h2>' . esc_html__('Import table', 'excel-table-block') . '</h2>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" enctype="multipart/form-data">';
        echo '<input type="hidden" name="action" value="etb_import_table">';
        wp_nonce_field(self::NONCE_ACTION, self::NONCE_NAME);
        echo '<table class="form-table" role="presentation"><tbody>';
        echo '<tr><th scope="row"><label for="etb_title">' . esc_html__('Table name', 'excel-table-block') . '</label></th><td><input name="etb_title" id="etb_title" class="regular-text" required></td></tr>';
        echo '<tr><th scope="row"><label for="etb_file">' . esc_html__('Excel or CSV file', 'excel-table-block') . '</label></th><td><input type="file" name="etb_file" id="etb_file" accept=".xlsx,.csv,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required></td></tr>';
        echo '</tbody></table>';
        submit_button(__('Import', 'excel-table-block'));
        echo '</form>';
        echo '</div>';
    }

    private function render_table_list(): void
    {
        $tables = get_posts([
            'post_type' => self::POST_TYPE,
            'post_status' => 'publish',
            'numberposts' => -1,
            'orderby' => 'date',
            'order' => 'DESC',
        ]);

        echo '<div class="etb-panel">';
        echo '<h2>' . esc_html__('Saved tables', 'excel-table-block') . '</h2>';

        if (!$tables) {
            echo '<p>' . esc_html__('No imported tables yet.', 'excel-table-block') . '</p>';
            echo '</div>';
            return;
        }

        echo '<table class="widefat striped"><thead><tr>';
        echo '<th>' . esc_html__('Name', 'excel-table-block') . '</th>';
        echo '<th>' . esc_html__('Shortcode', 'excel-table-block') . '</th>';
        echo '<th>' . esc_html__('Actions', 'excel-table-block') . '</th>';
        echo '</tr></thead><tbody>';

        foreach ($tables as $table) {
            $edit_url = admin_url('admin.php?page=excel-table-block&table_id=' . absint($table->ID));
            $delete_url = wp_nonce_url(
                admin_url('admin-post.php?action=etb_delete_table&table_id=' . absint($table->ID)),
                self::NONCE_ACTION,
                self::NONCE_NAME
            );

            echo '<tr>';
            echo '<td><strong>' . esc_html(get_the_title($table)) . '</strong></td>';
            echo '<td><code>[excel_table id="' . esc_html((string) $table->ID) . '"]</code></td>';
            echo '<td><a class="button" href="' . esc_url($edit_url) . '">' . esc_html__('Edit', 'excel-table-block') . '</a> ';
            echo '<a class="button button-link-delete" href="' . esc_url($delete_url) . '" onclick="return confirm(\'' . esc_js(__('Delete this table?', 'excel-table-block')) . '\');">' . esc_html__('Delete', 'excel-table-block') . '</a></td>';
            echo '</tr>';
        }

        echo '</tbody></table>';
        echo '</div>';
    }

    private function render_editor(int $table_id): void
    {
        $post = get_post($table_id);
        if (!$post || $post->post_type !== self::POST_TYPE) {
            return;
        }

        $data = $this->normalize_grid(get_post_meta($table_id, self::META_DATA, true));
        $style = $this->normalize_style(get_post_meta($table_id, self::META_STYLE, true));

        echo '<div class="etb-panel">';
        echo '<h2>' . esc_html(sprintf(__('Edit: %s', 'excel-table-block'), get_the_title($post))) . '</h2>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" id="etb-editor-form">';
        echo '<input type="hidden" name="action" value="etb_save_table">';
        echo '<input type="hidden" name="table_id" value="' . esc_attr((string) $table_id) . '">';
        wp_nonce_field(self::NONCE_ACTION, self::NONCE_NAME);

        echo '<table class="form-table" role="presentation"><tbody>';
        echo '<tr><th scope="row"><label for="etb_edit_title">' . esc_html__('Table name', 'excel-table-block') . '</label></th><td><input name="etb_edit_title" id="etb_edit_title" class="regular-text" value="' . esc_attr(get_the_title($post)) . '" required></td></tr>';
        echo '<tr><th scope="row">' . esc_html__('Colors', 'excel-table-block') . '</th><td class="etb-colors">';
        $this->color_input('header_bg', __('Header background', 'excel-table-block'), $style['header_bg']);
        $this->color_input('header_text', __('Header text', 'excel-table-block'), $style['header_text']);
        $this->color_input('row_bg', __('Row background', 'excel-table-block'), $style['row_bg']);
        $this->color_input('alt_row_bg', __('Alternate row background', 'excel-table-block'), $style['alt_row_bg']);
        $this->color_input('text', __('Text', 'excel-table-block'), $style['text']);
        $this->color_input('border', __('Border', 'excel-table-block'), $style['border']);
        echo '</td></tr>';
        echo '</tbody></table>';

        echo '<div class="etb-toolbar">';
        echo '<button type="button" class="button" id="etb-add-row">' . esc_html__('Add row', 'excel-table-block') . '</button>';
        echo '<button type="button" class="button" id="etb-add-column">' . esc_html__('Add column', 'excel-table-block') . '</button>';
        echo '<button type="button" class="button" id="etb-remove-row">' . esc_html__('Remove last row', 'excel-table-block') . '</button>';
        echo '<button type="button" class="button" id="etb-remove-column">' . esc_html__('Remove last column', 'excel-table-block') . '</button>';
        echo '</div>';

        echo '<div class="etb-grid-wrap"><table class="etb-grid" id="etb-grid"><tbody>';
        foreach ($data as $row_index => $row) {
            echo '<tr>';
            foreach ($row as $column_index => $cell) {
                echo '<td><textarea name="etb_data[' . esc_attr((string) $row_index) . '][' . esc_attr((string) $column_index) . ']" rows="2">' . esc_textarea($cell) . '</textarea></td>';
            }
            echo '</tr>';
        }
        echo '</tbody></table></div>';

        submit_button(__('Save table', 'excel-table-block'));
        echo '</form>';
        $this->admin_script();
        echo '</div>';
    }

    private function color_input(string $name, string $label, string $value): void
    {
        echo '<label><span>' . esc_html($label) . '</span><input type="color" name="etb_style[' . esc_attr($name) . ']" value="' . esc_attr($value) . '"></label>';
    }

    public function handle_import(): void
    {
        $this->verify_admin_request();

        $title = isset($_POST['etb_title']) ? sanitize_text_field(wp_unslash($_POST['etb_title'])) : '';
        $file = $_FILES['etb_file'] ?? null;
        $data = $file ? $this->parse_uploaded_file($file) : [];

        if (!$title || !$data) {
            $this->redirect_with_notice('error');
        }

        $table_id = wp_insert_post([
            'post_type' => self::POST_TYPE,
            'post_status' => 'publish',
            'post_title' => $title,
        ], true);

        if (is_wp_error($table_id)) {
            $this->redirect_with_notice('error');
        }

        update_post_meta((int) $table_id, self::META_DATA, $this->normalize_grid($data));
        update_post_meta((int) $table_id, self::META_STYLE, $this->default_style());

        wp_safe_redirect(admin_url('admin.php?page=excel-table-block&table_id=' . (int) $table_id . '&etb_notice=imported'));
        exit;
    }

    public function handle_save(): void
    {
        $this->verify_admin_request();

        $table_id = isset($_POST['table_id']) ? absint($_POST['table_id']) : 0;
        $post = get_post($table_id);
        if (!$post || $post->post_type !== self::POST_TYPE) {
            $this->redirect_with_notice('error');
        }

        $title = isset($_POST['etb_edit_title']) ? sanitize_text_field(wp_unslash($_POST['etb_edit_title'])) : get_the_title($post);
        $raw_data = isset($_POST['etb_data']) && is_array($_POST['etb_data']) ? wp_unslash($_POST['etb_data']) : [];
        $raw_style = isset($_POST['etb_style']) && is_array($_POST['etb_style']) ? wp_unslash($_POST['etb_style']) : [];

        wp_update_post([
            'ID' => $table_id,
            'post_title' => $title,
        ]);

        update_post_meta($table_id, self::META_DATA, $this->normalize_grid($raw_data));
        update_post_meta($table_id, self::META_STYLE, $this->normalize_style($raw_style));

        wp_safe_redirect(admin_url('admin.php?page=excel-table-block&table_id=' . $table_id . '&etb_notice=saved'));
        exit;
    }

    public function handle_delete(): void
    {
        $this->verify_admin_request();
        $table_id = isset($_GET['table_id']) ? absint($_GET['table_id']) : 0;

        if ($table_id) {
            wp_delete_post($table_id, true);
        }

        $this->redirect_with_notice('deleted');
    }

    public function render_shortcode($atts): string
    {
        $atts = is_array($atts) ? $atts : [];
        $atts = shortcode_atts(['id' => 0], $atts, 'excel_table');
        $table_id = absint($atts['id']);
        if (!$table_id) {
            return '';
        }

        $post = get_post($table_id);
        if (!$post || $post->post_type !== self::POST_TYPE) {
            return '';
        }

        $data = $this->normalize_grid(get_post_meta($table_id, self::META_DATA, true));
        if (!$data) {
            return '';
        }

        $style = $this->normalize_style(get_post_meta($table_id, self::META_STYLE, true));
        wp_enqueue_style('excel-table-block');

        $style_attr = sprintf(
            '--etb-header-bg:%s;--etb-header-text:%s;--etb-row-bg:%s;--etb-alt-row-bg:%s;--etb-text:%s;--etb-border:%s;',
            esc_attr($style['header_bg']),
            esc_attr($style['header_text']),
            esc_attr($style['row_bg']),
            esc_attr($style['alt_row_bg']),
            esc_attr($style['text']),
            esc_attr($style['border'])
        );

        ob_start();
        echo '<div class="etb-table-wrap" style="' . esc_attr($style_attr) . '">';
        echo '<table class="etb-table">';
        foreach ($data as $row_index => $row) {
            echo $row_index === 0 ? '<thead><tr>' : ($row_index === 1 ? '<tbody><tr>' : '<tr>');
            foreach ($row as $cell) {
                $tag = $row_index === 0 ? 'th' : 'td';
                echo '<' . $tag . '>' . esc_html($cell) . '</' . $tag . '>';
            }
            echo '</tr>';
            if ($row_index === 0) {
                echo '</thead>';
            }
        }
        if (count($data) > 1) {
            echo '</tbody>';
        }
        echo '</table></div>';

        return (string) ob_get_clean();
    }

    private function parse_uploaded_file(array $file): array
    {
        if (!isset($file['tmp_name'], $file['name']) || !is_uploaded_file($file['tmp_name'])) {
            return [];
        }

        $extension = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
        if ($extension === 'csv') {
            return $this->parse_csv((string) $file['tmp_name']);
        }

        if ($extension === 'xlsx') {
            return $this->parse_xlsx((string) $file['tmp_name']);
        }

        return [];
    }

    private function parse_csv(string $path): array
    {
        $rows = [];
        $handle = fopen($path, 'rb');
        if (!$handle) {
            return [];
        }

        $sample = fgets($handle);
        if ($sample === false) {
            fclose($handle);
            return [];
        }

        $delimiter = $this->detect_csv_delimiter($sample);
        rewind($handle);

        while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
            $rows[] = array_map('strval', $row);
        }

        fclose($handle);
        return $rows;
    }

    private function detect_csv_delimiter(string $sample): string
    {
        $delimiters = [',' => 0, ';' => 0, "\t" => 0];
        foreach ($delimiters as $delimiter => $count) {
            $delimiters[$delimiter] = substr_count($sample, $delimiter);
        }

        arsort($delimiters);
        $delimiter = ',';
        foreach ($delimiters as $candidate => $count) {
            $delimiter = (string) $candidate;
            break;
        }

        return $delimiter ?: ',';
    }

    private function parse_xlsx(string $path): array
    {
        if (!class_exists('ZipArchive')) {
            return [];
        }

        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            return [];
        }

        $shared_strings = $this->read_shared_strings($zip);
        $sheet_path = $this->first_sheet_path($zip);
        if (!$sheet_path) {
            $zip->close();
            return [];
        }

        $sheet_xml = $zip->getFromName($sheet_path);
        $zip->close();

        if (!$sheet_xml) {
            return [];
        }

        $xml = simplexml_load_string($sheet_xml);
        if (!$xml || !isset($xml->sheetData->row)) {
            return [];
        }

        $rows = [];
        foreach ($xml->sheetData->row as $row) {
            $row_values = [];
            foreach ($row->c as $cell) {
                $ref = (string) $cell['r'];
                $column_index = $this->column_index_from_ref($ref);
                while (count($row_values) < $column_index) {
                    $row_values[] = '';
                }

                $type = (string) $cell['t'];
                $value = isset($cell->v) ? (string) $cell->v : '';
                if ($type === 's' && $value !== '') {
                    $value = $shared_strings[(int) $value] ?? '';
                } elseif ($type === 'inlineStr' && isset($cell->is->t)) {
                    $value = (string) $cell->is->t;
                }

                $row_values[] = $value;
            }
            $rows[] = $row_values;
        }

        return $rows;
    }

    private function read_shared_strings($zip): array
    {
        $contents = $zip->getFromName('xl/sharedStrings.xml');
        if (!$contents) {
            return [];
        }

        $xml = simplexml_load_string($contents);
        if (!$xml || !isset($xml->si)) {
            return [];
        }

        $strings = [];
        foreach ($xml->si as $item) {
            if (isset($item->t)) {
                $strings[] = (string) $item->t;
                continue;
            }

            $parts = [];
            if (isset($item->r)) {
                foreach ($item->r as $run) {
                    $parts[] = isset($run->t) ? (string) $run->t : '';
                }
            }
            $strings[] = implode('', $parts);
        }

        return $strings;
    }

    private function first_sheet_path($zip): string
    {
        $workbook_xml = $zip->getFromName('xl/workbook.xml');
        $rels_xml = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if (!$workbook_xml || !$rels_xml) {
            return 'xl/worksheets/sheet1.xml';
        }

        $workbook = simplexml_load_string($workbook_xml);
        $rels = simplexml_load_string($rels_xml);
        if (!$workbook || !$rels || !isset($workbook->sheets->sheet[0])) {
            return 'xl/worksheets/sheet1.xml';
        }

        $namespaces = $workbook->getNamespaces(true);
        $relationship_id = '';
        if (isset($namespaces['r'])) {
            $attributes = $workbook->sheets->sheet[0]->attributes($namespaces['r']);
            $relationship_id = (string) ($attributes['id'] ?? '');
        }

        if (!$relationship_id) {
            return 'xl/worksheets/sheet1.xml';
        }

        $relationship_nodes = $rels->Relationship;
        $relationship_namespaces = $rels->getNamespaces(true);
        if (!$relationship_nodes->count() && isset($relationship_namespaces[''])) {
            $relationship_nodes = $rels->children($relationship_namespaces[''])->Relationship;
        }

        foreach ($relationship_nodes as $relationship) {
            if ((string) $relationship['Id'] === $relationship_id) {
                $target = ltrim((string) $relationship['Target'], '/');
                return strpos($target, 'xl/') === 0 ? $target : 'xl/' . $target;
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    private function column_index_from_ref(string $ref): int
    {
        preg_match('/^[A-Z]+/', strtoupper($ref), $matches);
        $letters = $matches[0] ?? 'A';
        $index = 0;
        for ($i = 0, $length = strlen($letters); $i < $length; $i++) {
            $index = ($index * 26) + (ord($letters[$i]) - 64);
        }

        return max(0, $index - 1);
    }

    private function normalize_grid($grid): array
    {
        if (!is_array($grid)) {
            return [['']];
        }

        $rows = [];
        $max_columns = 1;
        foreach ($grid as $row) {
            if (!is_array($row)) {
                continue;
            }

            $clean_row = array_map(static function ($cell): string {
                return sanitize_text_field((string) $cell);
            }, array_values($row));

            $max_columns = max($max_columns, count($clean_row));
            $rows[] = $clean_row;
        }

        if (!$rows) {
            return [['']];
        }

        foreach ($rows as &$row) {
            while (count($row) < $max_columns) {
                $row[] = '';
            }
        }
        unset($row);

        return $rows;
    }

    private function normalize_style($style): array
    {
        $defaults = $this->default_style();
        if (!is_array($style)) {
            return $defaults;
        }

        foreach ($defaults as $key => $value) {
            if (isset($style[$key]) && preg_match('/^#[0-9a-fA-F]{6}$/', (string) $style[$key])) {
                $defaults[$key] = (string) $style[$key];
            }
        }

        return $defaults;
    }

    private function default_style(): array
    {
        return [
            'header_bg' => '#1f2937',
            'header_text' => '#ffffff',
            'row_bg' => '#ffffff',
            'alt_row_bg' => '#f8fafc',
            'text' => '#111827',
            'border' => '#d1d5db',
        ];
    }

    private function verify_admin_request(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do this.', 'excel-table-block'));
        }

        check_admin_referer(self::NONCE_ACTION, self::NONCE_NAME);
    }

    private function redirect_with_notice(string $notice): void
    {
        wp_safe_redirect(admin_url('admin.php?page=excel-table-block&etb_notice=' . sanitize_key($notice)));
        exit;
    }

    private function frontend_css(): string
    {
        return '
.etb-table-wrap{overflow-x:auto;margin:1.5rem 0}
.etb-table{width:100%;border-collapse:collapse;color:var(--etb-text);background:var(--etb-row-bg)}
.etb-table th,.etb-table td{border:1px solid var(--etb-border);padding:.7rem .85rem;text-align:left;vertical-align:top}
.etb-table th{background:var(--etb-header-bg);color:var(--etb-header-text);font-weight:700}
.etb-table tbody tr:nth-child(even) td{background:var(--etb-alt-row-bg)}
.etb-table tbody tr:nth-child(odd) td{background:var(--etb-row-bg)}
';
    }

    private function admin_css(): void
    {
        echo '<style>
.etb-admin .etb-panel{background:#fff;border:1px solid #dcdcde;margin:18px 0;padding:18px;max-width:1180px}
.etb-colors{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:12px 18px;max-width:900px}
.etb-colors label{display:flex;align-items:center;justify-content:space-between;gap:12px}
.etb-colors span{font-weight:600}
.etb-toolbar{display:flex;flex-wrap:wrap;gap:8px;margin:12px 0}
.etb-grid-wrap{overflow:auto;border:1px solid #dcdcde;max-height:620px}
.etb-grid{border-collapse:collapse;background:#fff}
.etb-grid td{border:1px solid #dcdcde;padding:0;min-width:150px}
.etb-grid textarea{display:block;width:100%;min-width:150px;border:0;box-shadow:none;resize:vertical;padding:8px;font-family:inherit}
.etb-grid tr:first-child textarea{font-weight:700;background:#f6f7f7}
</style>';
    }

    private function admin_script(): void
    {
        echo '<script>
(function(){
    const grid = document.getElementById("etb-grid");
    if (!grid) return;
    const body = grid.tBodies[0];

    function updateNames() {
        Array.from(body.rows).forEach(function(row, rowIndex) {
            Array.from(row.cells).forEach(function(cell, columnIndex) {
                const textarea = cell.querySelector("textarea");
                textarea.name = "etb_data[" + rowIndex + "][" + columnIndex + "]";
            });
        });
    }

    function makeCell() {
        const cell = document.createElement("td");
        const textarea = document.createElement("textarea");
        textarea.rows = 2;
        cell.appendChild(textarea);
        return cell;
    }

    document.getElementById("etb-add-row").addEventListener("click", function() {
        const columns = body.rows[0] ? body.rows[0].cells.length : 1;
        const row = body.insertRow();
        for (let i = 0; i < columns; i++) row.appendChild(makeCell());
        updateNames();
    });

    document.getElementById("etb-add-column").addEventListener("click", function() {
        Array.from(body.rows).forEach(function(row) {
            row.appendChild(makeCell());
        });
        if (!body.rows.length) {
            const row = body.insertRow();
            row.appendChild(makeCell());
        }
        updateNames();
    });

    document.getElementById("etb-remove-row").addEventListener("click", function() {
        if (body.rows.length > 1) body.deleteRow(body.rows.length - 1);
        updateNames();
    });

    document.getElementById("etb-remove-column").addEventListener("click", function() {
        if (!body.rows[0] || body.rows[0].cells.length <= 1) return;
        Array.from(body.rows).forEach(function(row) {
            row.deleteCell(row.cells.length - 1);
        });
        updateNames();
    });
})();
</script>';
    }
}

new Excel_Table_Block_Plugin();
