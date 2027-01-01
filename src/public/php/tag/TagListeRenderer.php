<?php
/**
 * RENDERER : TagListeRenderer
 * Rendu du template HTML pour la page d'exploration et d'administration des tags (US-096).
 */

class TagListeRenderer
{
    public static function render(array $data): string
    {
        extract($data);
        ob_start();
        include __DIR__ . '/views/tag_liste_view.phtml';
        return (string)ob_get_clean();
    }
}
