/**
 * Gestion de la page d'exploration & administration des tags (tag_liste.php) — US-096.
 * - Éditeur : création d'un tag avec choix de catégorie et couleur pastel (aperçu temps réel)
 * - Admin : renommage, changement catégorie/couleur via modale et suppression avec confirmation
 */
(function () {
    'use strict';

    var ALLOWED_COLORS = [
        'ciel', 'menthe', 'pistache', 'citron', 'sable',
        'peche', 'corail', 'rose', 'lilas', 'lavande'
    ];

    function notify(type, message) {
        if (window.toastr && typeof window.toastr[type] === 'function') {
            window.toastr[type](message);
        } else if (type === 'error') {
            window.alert(message);
        }
    }

    function applyColorClass(el, colorKey) {
        if (!el) return;
        ALLOWED_COLORS.forEach(function (c) {
            el.classList.remove('tag-color-' + c);
        });
        var safe = ALLOWED_COLORS.indexOf(colorKey) !== -1 ? colorKey : 'ciel';
        el.classList.add('tag-color-' + safe);
    }

    function selectSwatch(container, hiddenInput, colorKey, previewEl) {
        if (!container || !hiddenInput) return;
        var safe = ALLOWED_COLORS.indexOf(colorKey) !== -1 ? colorKey : 'ciel';
        hiddenInput.value = safe;
        var swatches = container.querySelectorAll('.tag-swatch-btn');
        swatches.forEach(function (sw) {
            var active = sw.getAttribute('data-color') === safe;
            sw.classList.toggle('active', active);
            sw.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
        applyColorClass(previewEl, safe);
    }

    function postAjax(url, data) {
        var body = new URLSearchParams();
        Object.keys(data).forEach(function (k) {
            body.append(k, data[k]);
        });
        return fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
            body: body.toString(),
            credentials: 'same-origin'
        }).then(function (resp) {
            return resp.json().then(function (json) {
                if (!resp.ok || !json.ok) {
                    throw new Error(json.error || 'Une erreur est survenue.');
                }
                return json;
            });
        });
    }

    function initTagAdmin() {
        var root = document.getElementById('tag-admin-page');
        if (!root) return;

        var ajaxUrl = root.getAttribute('data-ajax-url') || 'tag_ajax.php';
        var defaultColors = {};
        try {
            defaultColors = JSON.parse(root.getAttribute('data-default-colors') || '{}') || {};
        } catch (e) {
            defaultColors = {};
        }

        // --- Formulaire de création (Éditeur / Admin) ---
        var createForm = document.getElementById('form-admin-create-tag');
        var createNom = document.getElementById('create-tag-nom');
        var createCat = document.getElementById('create-tag-categorie');
        var createColor = document.getElementById('create-tag-couleur');
        var createSwatches = document.getElementById('create-tag-swatches');
        var createPreview = document.getElementById('create-tag-preview');

        if (createNom && createPreview) {
            createNom.addEventListener('input', function () {
                var val = createNom.value.trim();
                createPreview.textContent = val || 'Nouveau tag';
            });
        }

        if (createSwatches && createColor) {
            createSwatches.addEventListener('click', function (ev) {
                var sw = ev.target.closest('.tag-swatch-btn');
                if (!sw) return;
                selectSwatch(createSwatches, createColor, sw.getAttribute('data-color'), createPreview);
            });
        }

        if (createCat && createSwatches && createColor) {
            createCat.addEventListener('change', function () {
                var defColor = defaultColors[createCat.value];
                if (defColor) {
                    selectSwatch(createSwatches, createColor, defColor, createPreview);
                }
            });
        }

        if (createForm) {
            createForm.addEventListener('submit', function (ev) {
                ev.preventDefault();
                var nom = createNom ? createNom.value.trim() : '';
                if (!nom) return;

                var btn = document.getElementById('btn-admin-create-tag');
                if (btn) btn.disabled = true;

                postAjax(ajaxUrl, {
                    action: 'create',
                    nom: nom,
                    categorie: createCat ? createCat.value : 'Thème',
                    couleur: createColor ? createColor.value : 'rose'
                }).then(function (json) {
                    notify('success', json.message || 'Tag créé.');
                    window.location.href = 'tag_liste.php';
                }).catch(function (err) {
                    notify('error', err.message);
                    if (btn) btn.disabled = false;
                });
            });
        }

        // --- Édition / Renommage & Suppression (Admin) ---
        var editId = document.getElementById('edit-tag-id');
        var editNom = document.getElementById('edit-tag-nom');
        var editCat = document.getElementById('edit-tag-categorie');
        var editColor = document.getElementById('edit-tag-couleur');
        var editSwatches = document.getElementById('edit-tag-swatches');
        var editPreview = document.getElementById('edit-tag-preview');
        var editForm = document.getElementById('form-edit-tag');

        function openEditModal(btn) {
            if (!btn || !editId || !editNom || !editCat || !editColor) return;
            var tagId = btn.getAttribute('data-tag-id');
            var tagName = btn.getAttribute('data-tag-name') || '';
            var tagCat = btn.getAttribute('data-tag-category') || 'Thème';
            var tagCol = btn.getAttribute('data-tag-color') || 'ciel';

            editId.value = tagId;
            editNom.value = tagName;
            editCat.value = tagCat;
            if (editPreview) {
                editPreview.textContent = tagName || 'Aperçu';
            }
            selectSwatch(editSwatches, editColor, tagCol, editPreview);

            if (window.jQuery && typeof window.jQuery('#editTagModal').modal === 'function') {
                window.jQuery('#editTagModal').modal('show');
            }
        }

        root.addEventListener('click', function (ev) {
            var editBtn = ev.target.closest('.btn-edit-tag');
            if (editBtn) {
                openEditModal(editBtn);
                return;
            }

            var delBtn = ev.target.closest('.btn-delete-tag');
            if (delBtn) {
                var tagId = delBtn.getAttribute('data-tag-id');
                var tagName = delBtn.getAttribute('data-tag-name') || '';
                var tagCount = parseInt(delBtn.getAttribute('data-tag-count') || '0', 10);
                var msg = tagCount > 0
                    ? 'Supprimer définitivement le tag « ' + tagName + ' » ? Il est actuellement posé sur ' + tagCount + ' chanson(s).'
                    : 'Supprimer définitivement le tag « ' + tagName + ' » ?';
                if (!window.confirm(msg)) {
                    return;
                }
                delBtn.disabled = true;
                postAjax(ajaxUrl, {
                    action: 'delete',
                    id: tagId
                }).then(function (json) {
                    notify('info', json.message || 'Tag supprimé.');
                    window.location.href = 'tag_liste.php';
                }).catch(function (err) {
                    notify('error', err.message);
                    delBtn.disabled = false;
                });
            }
        });

        if (editNom && editPreview) {
            editNom.addEventListener('input', function () {
                editPreview.textContent = editNom.value.trim() || 'Aperçu';
            });
        }

        if (editSwatches && editColor) {
            editSwatches.addEventListener('click', function (ev) {
                var sw = ev.target.closest('.tag-swatch-btn');
                if (!sw) return;
                selectSwatch(editSwatches, editColor, sw.getAttribute('data-color'), editPreview);
            });
        }

        if (editForm) {
            editForm.addEventListener('submit', function (ev) {
                ev.preventDefault();
                var btn = document.getElementById('btn-save-edit-tag');
                if (btn) btn.disabled = true;

                postAjax(ajaxUrl, {
                    action: 'update',
                    id: editId ? editId.value : '',
                    nom: editNom ? editNom.value.trim() : '',
                    categorie: editCat ? editCat.value : 'Thème',
                    couleur: editColor ? editColor.value : 'ciel'
                }).then(function (json) {
                    notify('success', json.message || 'Tag mis à jour.');
                    window.location.href = 'tag_liste.php';
                }).catch(function (err) {
                    notify('error', err.message);
                    if (btn) btn.disabled = false;
                });
            });
        }

        // Ouverture automatique via ?edit=<id>
        var autoEditId = parseInt(root.getAttribute('data-auto-edit-id') || '0', 10);
        if (autoEditId > 0) {
            var targetBtn = root.querySelector('.btn-edit-tag[data-tag-id="' + autoEditId + '"]');
            if (targetBtn) {
                openEditModal(targetBtn);
            }
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initTagAdmin);
    } else {
        initTagAdmin();
    }
})();
