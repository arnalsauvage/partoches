/**
 * MODULE JS : params_api_keys.js
 * Gestion AJAX de l'onglet Clés API (super-admin uniquement, US-097).
 * Zéro attribut style inline, échappement HTML systématique.
 */

(function ($) {
    'use strict';

    function escapeHtml(value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function copyTextToClipboard(text, successMsg) {
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(function () {
                if (window.toastr) toastr.success(successMsg);
            }).catch(function () {
                fallbackCopy(text, successMsg);
            });
            return;
        }
        fallbackCopy(text, successMsg);
    }

    function fallbackCopy(text, successMsg) {
        var $tmp = $('<textarea>', { readonly: true }).val(text).addClass('sr-only');
        $('body').append($tmp);
        $tmp[0].select();
        try {
            document.execCommand('copy');
            if (window.toastr) toastr.success(successMsg);
        } catch (e) {
            if (window.toastr) toastr.warning('Copie automatique indisponible — copiez manuellement le champ.');
        }
        $tmp.remove();
    }

    function getStatusLabel(status) {
        if (status === 'active') return 'Active';
        if (status === 'revoked') return 'Désactivée';
        if (status === 'expired') return 'Expirée';
        return status || 'Active';
    }

    function renderKeysTable(keys) {
        var $tbody = $('#apiKeysTableBody');
        if (!$tbody.length) return;

        if (!Array.isArray(keys) || keys.length === 0) {
            $tbody.html('<tr><td colspan="7" class="text-center text-muted">Aucune clé API configurée pour le moment.</td></tr>');
            return;
        }

        var html = keys.map(function (row) {
            var id = Number(row.id || 0);
            var status = String(row.status || 'active');
            var statusLabel = getStatusLabel(status);
            var isActive = Boolean(row.is_active);
            var toggleTarget = isActive ? 0 : 1;
            var toggleLabel = isActive ? 'Désactiver' : 'Réactiver';
            var lastUsed = row.last_used_at ? String(row.last_used_at) : 'Jamais';
            var expiresTxt = row.expires_at ? String(row.expires_at) : 'Aucune';
            var usageCount = Number(row.usage_count || 0);
            var scopes = Array.isArray(row.scopes) ? row.scopes : [];
            var scopeBadges = scopes.map(function (sc) {
                return '<span class="api-scope-badge">' + escapeHtml(sc) + '</span>';
            }).join('');

            return '<tr>'
                + '<td><strong>' + escapeHtml(row.name) + '</strong></td>'
                + '<td><code class="api-prefix-code">' + escapeHtml(row.key_prefix) + '…</code></td>'
                + '<td><div class="api-scope-badges">' + scopeBadges + '</div></td>'
                + '<td><span class="api-status-badge api-status-badge--' + escapeHtml(status) + '">' + escapeHtml(statusLabel) + '</span></td>'
                + '<td><div>' + usageCount + ' appel(s)</div><div class="api-key-usage-meta">' + escapeHtml(lastUsed) + '</div></td>'
                + '<td>' + escapeHtml(expiresTxt) + '</td>'
                + '<td class="api-key-actions-cell">'
                + '<button type="button" class="btn btn-xs btn-default btn-toggle-api-key" data-id="' + id + '" data-active="' + toggleTarget + '">' + escapeHtml(toggleLabel) + '</button> '
                + '<button type="button" class="btn btn-xs btn-danger btn-delete-api-key" data-id="' + id + '" data-name="' + escapeHtml(row.name) + '">Révoquer</button>'
                + '</td>'
                + '</tr>';
        }).join('');

        $tbody.html(html);
    }

    function getSelectedScopes() {
        var scopes = [];
        $('.api-scope-checkbox:checked').each(function () {
            scopes.push($(this).val());
        });
        return scopes;
    }

    $(document).ready(function () {
        if (!$('#dj-api-keys').length) {
            return;
        }

        // Presets 1 clic
        $(document).on('click', '.api-preset-btn', function () {
            var $btn = $(this);
            var rawScopes = $btn.attr('data-scopes') || '[]';
            var presetScopes = [];
            try {
                presetScopes = JSON.parse(rawScopes);
            } catch (e) {
                presetScopes = [];
            }

            $('.api-preset-btn').removeClass('active');
            $btn.addClass('active');

            $('.api-scope-checkbox').prop('checked', false);
            presetScopes.forEach(function (scope) {
                $('.api-scope-checkbox[value="' + scope + '"]').prop('checked', true);
            });
        });

        // Création d'une nouvelle clé API
        $(document).on('click', '#btnCreateApiKey', function () {
            var name = $.trim($('#apiKeyNameInput').val());
            var scopes = getSelectedScopes();
            var expiresDays = Number($('#apiKeyExpiresSelect').val() || 0);

            if (name.length < 2) {
                if (window.toastr) toastr.warning('Indiquez un nom d\'application (au moins 2 caractères).');
                $('#apiKeyNameInput').focus();
                return;
            }
            if (scopes.length === 0) {
                if (window.toastr) toastr.warning('Sélectionnez au moins une permission (scope) ou un preset.');
                return;
            }

            var $btn = $(this);
            var oldHtml = $btn.html();
            $btn.prop('disabled', true).html('<span class="glyphicon glyphicon-refresh spin"></span> Génération...');

            $.post('', {
                action: 'api_key_create',
                name: name,
                scopes: scopes,
                expires_days: expiresDays
            }, function (res) {
                if (res && res.ok && res.raw_key) {
                    var apiBase = $('#dj-api-keys').attr('data-api-base') || (window.location.origin + '/api/v1');
                    var curlCmd = 'curl -H "Authorization: Bearer ' + res.raw_key + '" "' + apiBase + '/ping"';

                    $('#apiKeySecretValue').val(res.raw_key);
                    $('#apiKeyCurlValue').val(curlCmd);
                    $('#apiKeySecretBox').removeClass('api-key-hidden');
                    $('#apiKeyNameInput').val('');

                    if (Array.isArray(res.keys)) {
                        renderKeysTable(res.keys);
                    }
                    if (window.toastr) toastr.success('Clé API générée ! Copiez-la immédiatement.');
                } else {
                    if (window.toastr) toastr.error((res && res.error) ? res.error : 'Erreur lors de la génération.');
                }
            }, 'json').fail(function (xhr) {
                var msg = (xhr.responseJSON && xhr.responseJSON.error) ? xhr.responseJSON.error : 'Erreur technique lors de la génération.';
                if (window.toastr) toastr.error(msg);
            }).always(function () {
                $btn.prop('disabled', false).html(oldHtml);
            });
        });

        // Copie presse-papiers
        $(document).on('click', '#btnCopyApiKey', function () {
            var val = $('#apiKeySecretValue').val();
            if (val) copyTextToClipboard(val, 'Clé API copiée dans le presse-papiers.');
        });

        $(document).on('click', '#btnCopyApiCurl', function () {
            var val = $('#apiKeyCurlValue').val();
            if (val) copyTextToClipboard(val, 'Commande curl copiée.');
        });

        // Activation / Désactivation
        $(document).on('click', '.btn-toggle-api-key', function () {
            var $btn = $(this);
            var id = Number($btn.data('id') || 0);
            var targetActive = Number($btn.data('active') || 0);
            if (id <= 0) return;

            $btn.prop('disabled', true);
            $.post('', {
                action: 'api_key_toggle',
                id: id,
                is_active: targetActive
            }, function (res) {
                if (res && res.ok) {
                    if (Array.isArray(res.keys)) {
                        renderKeysTable(res.keys);
                    }
                    if (window.toastr) toastr.success(res.message || 'Statut mis à jour.');
                } else {
                    if (window.toastr) toastr.error((res && res.error) ? res.error : 'Erreur de mise à jour.');
                    $btn.prop('disabled', false);
                }
            }, 'json').fail(function (xhr) {
                var msg = (xhr.responseJSON && xhr.responseJSON.error) ? xhr.responseJSON.error : 'Erreur technique.';
                if (window.toastr) toastr.error(msg);
                $btn.prop('disabled', false);
            });
        });

        // Révocation définitive
        $(document).on('click', '.btn-delete-api-key', function () {
            var $btn = $(this);
            var id = Number($btn.data('id') || 0);
            var name = String($btn.data('name') || '');
            if (id <= 0) return;

            if (!confirm('Révoquer définitivement la clé API « ' + name + ' » ?\n\nToute application utilisant cette clé sera immédiatement bloquée.')) {
                return;
            }

            $btn.prop('disabled', true);
            $.post('', {
                action: 'api_key_delete',
                id: id
            }, function (res) {
                if (res && res.ok) {
                    if (Array.isArray(res.keys)) {
                        renderKeysTable(res.keys);
                    }
                    if (window.toastr) toastr.success(res.message || 'Clé révoquée.');
                } else {
                    if (window.toastr) toastr.error((res && res.error) ? res.error : 'Erreur lors de la révocation.');
                    $btn.prop('disabled', false);
                }
            }, 'json').fail(function (xhr) {
                var msg = (xhr.responseJSON && xhr.responseJSON.error) ? xhr.responseJSON.error : 'Erreur technique.';
                if (window.toastr) toastr.error(msg);
                $btn.prop('disabled', false);
            });
        });
    });
})(jQuery);
