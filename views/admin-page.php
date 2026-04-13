<?php
if (!defined('ABSPATH')) {
    exit;
}
?>
<div class="wrap">
    <h1>XML Annonces Cleaner</h1>

    <?php if ($status === 'success') : ?>
        <div class="notice notice-success is-dismissible">
            <p>
                <?php
                echo esc_html(
                    'Import terminé : ' . $imported . ' annonce(s) insérée(s), '
                    . $skipped . ' ignorée(s), '
                    . $failed . ' erreur(s).'
                );
                ?>
            </p>
        </div>
    <?php elseif ($status === 'error') : ?>
        <div class="notice notice-error is-dismissible">
            <p><?php echo esc_html($message !== '' ? $message : 'L\'import XML a échoué.'); ?></p>
        </div>
    <?php endif; ?>

    <form id="xml-cleaner-form" method="post" enctype="multipart/form-data" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="upload_xml">
        <?php wp_nonce_field('upload_xml_action', 'upload_xml_nonce'); ?>

        <div class="xml-cleaner-grid">
            <div class="postbox">
                <h2 class="hndle" style="padding-left: 16px;">Import XML</h2>
                <div class="inside">
                    <div id="xml-cleaner-dropzone" class="xml-cleaner-dropzone">
                        <p><strong>Glissez-déposez votre fichier XML ici</strong></p>
                        <p>ou choisissez un fichier depuis votre ordinateur.</p>
                        <input id="xml-cleaner-input" type="file" name="xml_file" accept=".xml,text/xml,application/xml" required>
                        <button type="button" class="button" id="xml-cleaner-choose">Choisir un fichier</button>
                        <div id="xml-cleaner-filename" class="xml-cleaner-filename"></div>
                    </div>
                    <p class="description">
                        Type de contenu cible : <code><?php echo esc_html($target_post_type); ?></code>
                    </p>
                    <div class="xml-cleaner-actions">
                        <button type="submit" class="button button-primary" id="xml-cleaner-submit">Upload XML</button>
                    </div>
                    <div id="xml-cleaner-status" class="xml-cleaner-status" aria-live="polite"></div>
                </div>
            </div>

            <div class="postbox">
                <h2 class="hndle" style="padding-left: 16px;">Logs</h2>
                <div class="inside">
                    <div id="xml-cleaner-logs" class="xml-cleaner-logs" aria-live="polite">
                        <?php if ($recent_logs) : ?>
                            <?php foreach ($recent_logs as $entry) : ?>
                                <?php
                                $type = isset($entry['type']) ? sanitize_key((string) $entry['type']) : 'info';
                                if (!in_array($type, ['info', 'success', 'warning', 'error'], true)) {
                                    $type = 'info';
                                }
                                $message_text = isset($entry['message']) ? (string) $entry['message'] : '';
                                if ($message_text === '') {
                                    continue;
                                }
                                $time_text = isset($entry['created_at']) ? (string) $entry['created_at'] : '';
                                ?>
                                <p class="xml-cleaner-log is-<?php echo esc_attr($type); ?>">
                                    <?php
                                    echo esc_html(
                                        ($time_text !== '' ? '[' . $time_text . '] ' : '')
                                        . $message_text
                                    );
                                    ?>
                                </p>
                            <?php endforeach; ?>
                        <?php else : ?>
                            <p class="description">Les étapes de traitement des annonces seront affichées ici.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <div id="xml-cleaner-progress" class="xml-cleaner-progress" aria-live="polite">
            <div class="xml-cleaner-progress-bar"><span id="xml-cleaner-progress-fill"></span></div>
            <div id="xml-cleaner-progress-label" class="xml-cleaner-progress-label">0%</div>
            <div id="xml-cleaner-progress-stats" class="xml-cleaner-progress-stats">Préparation de l’import...</div>
        </div>
    </form>
</div>
