/**
 * Gestion interactive des tags sur la fiche chanson (chanson_voir.php) — US-096.
 * - Ajout en 2 clics (ouverture du panneau -> clic bouton pastel)
 * - Création rapide à la volée avec choix de catégorie et couleur pastel
 * - Retrait au survol (ou visible sur tactile) avec confirmation
 */
(function () {
    'use strict';

    function notify(type, message) {
        if (window.toastr && typeof window.toastr[type] === 'function') {
            window.toastr[type](message);
        } else if (type === 'error') {
            window.alert(message);
        }
    }

    function escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function colorClass(colorKey) {
        var allowed = [
            'ciel', 'menthe', 'pistache', 'citron', 'sable',
            'peche', 'corail', 'rose', 'lilas', 'lavande'
        ];
        return allowed.indexOf(colorKey) !== -1 ? 'tag-color-' + colorKey : 'tag-color-ciel';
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

    function initChansonTags() {
        var section = document.getElementById('chanson-tags-section');
        if (!section || section.getAttribute('data-can-edit') !== '1') {
            return;
        }

        var chansonId = section.getAttribute('data-chanson-id');
        var ajaxUrl = section.getAttribute('data-ajax-url') || '../tag/tag_ajax.php';
        var playlistUrl = section.getAttribute('data-playlist-url') || '../playlist/playlist_voir.php?tag=';
        var defaultColors = {};
        try {
            defaultColors = JSON.parse(section.getAttribute('data-default-colors') || '{}') || {};
        } catch (e) {
            defaultColors = {};
        }

        var tagsList = document.getElementById('chanson-tags-list');
        var emptyLabel = document.getElementById('chanson-tags-empty');
        var openBtn = document.getElementById('btn-open-tag-picker');
        var closeBtn = document.getElementById('btn-close-tag-picker');
        var panel = document.getElementById('tag-picker-panel');
        var groupsContainer = document.getElementById('tag-picker-groups');
        var pickerEmpty = document.getElementById('tag-picker-empty');
        var quickForm = document.getElementById('form-create-tag-quick');
        var quickName = document.getElementById('quick-tag-name');
        var quickCategory = document.getElementById('quick-tag-category');
        var quickColor = document.getElementById('quick-tag-color');
        var swatchesContainer = document.getElementById('quick-tag-swatches');

        function setPanelOpen(isOpen) {
            if (!panel || !openBtn) return;
            panel.classList.toggle('tag-picker-hidden', !isOpen);
            openBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        }

        function refreshEmptyStates() {
            if (emptyLabel && tagsList) {
                var countAttached = tagsList.querySelectorAll('.tag-pill-wrapper').length;
                emptyLabel.classList.toggle('tag-picker-hidden', countAttached > 0);
            }
            if (groupsContainer && pickerEmpty) {
                var totalAvailable = 0;
                var groups = groupsContainer.querySelectorAll('.tag-picker-group');
                groups.forEach(function (g) {
                    var count = g.querySelectorAll('.tag-picker-btn').length;
                    totalAvailable += count;
                    g.classList.toggle('tag-picker-hidden', count === 0);
                });
                pickerEmpty.classList.toggle('tag-picker-hidden', totalAvailable > 0);
            }
        }

        function appendAttachedTag(tag) {
            if (!tagsList) return;
            if (tagsList.querySelector('.tag-pill-wrapper[data-tag-id="' + tag.id + '"]')) {
                return;
            }
            var wrapper = document.createElement('span');
            wrapper.className = 'tag-pill-wrapper ' + colorClass(tag.couleur);
            wrapper.setAttribute('data-tag-id', String(tag.id));
            wrapper.setAttribute('data-tag-name', tag.nom);
            wrapper.setAttribute('data-tag-slug', tag.slug);
            wrapper.setAttribute('data-tag-category', tag.categorie);
            wrapper.setAttribute('data-tag-color', tag.couleur);

            wrapper.innerHTML =
                '<a href="' + escapeHtml(playlistUrl + encodeURIComponent(tag.slug)) + '"' +
                ' class="tag-pill-link"' +
                ' title="Voir toutes les chansons avec le tag « ' + escapeHtml(tag.nom) + ' » (' + escapeHtml(tag.categorie) + ')">' +
                escapeHtml(tag.nom) + '</a>' +
                '<button type="button" class="tag-pill-remove"' +
                ' data-tag-id="' + escapeHtml(tag.id) + '"' +
                ' data-tag-name="' + escapeHtml(tag.nom) + '"' +
                ' title="Retirer le tag « ' + escapeHtml(tag.nom) + ' »"' +
                ' aria-label="Retirer le tag ' + escapeHtml(tag.nom) + '">&times;</button>';

            if (emptyLabel && emptyLabel.parentNode === tagsList) {
                tagsList.insertBefore(wrapper, emptyLabel);
            } else {
                tagsList.appendChild(wrapper);
            }
            refreshEmptyStates();
        }

        function removePickerButton(tagId) {
            if (!groupsContainer) return;
            var btn = groupsContainer.querySelector('.tag-picker-btn[data-tag-id="' + tagId + '"]');
            if (btn && btn.parentNode) {
                btn.parentNode.removeChild(btn);
            }
            refreshEmptyStates();
        }

        function addPickerButton(tag) {
            if (!groupsContainer) return;
            if (groupsContainer.querySelector('.tag-picker-btn[data-tag-id="' + tag.id + '"]')) {
                return;
            }
            var group = groupsContainer.querySelector('.tag-picker-group[data-category-group="' + tag.categorie + '"]');
            if (!group) {
                group = groupsContainer.querySelector('.tag-picker-group');
            }
            if (!group) return;

            var btnContainer = group.querySelector('.tag-picker-group-buttons');
            if (!btnContainer) return;

            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'tag-picker-btn ' + colorClass(tag.couleur);
            btn.setAttribute('data-tag-id', String(tag.id));
            btn.setAttribute('data-tag-name', tag.nom);
            btn.setAttribute('data-tag-slug', tag.slug);
            btn.setAttribute('data-tag-category', tag.categorie);
            btn.setAttribute('data-tag-color', tag.couleur);
            btn.textContent = tag.nom;

            var existingBtns = Array.prototype.slice.call(btnContainer.querySelectorAll('.tag-picker-btn'));
            var inserted = false;
            for (var i = 0; i < existingBtns.length; i++) {
                if (existingBtns[i].textContent.localeCompare(tag.nom, 'fr') > 0) {
                    btnContainer.insertBefore(btn, existingBtns[i]);
                    inserted = true;
                    break;
                }
            }
            if (!inserted) {
                btnContainer.appendChild(btn);
            }
            refreshEmptyStates();
        }

        function selectSwatch(colorKey) {
            if (!quickColor || !swatchesContainer) return;
            quickColor.value = colorKey;
            var swatches = swatchesContainer.querySelectorAll('.tag-swatch-btn');
            swatches.forEach(function (sw) {
                var active = sw.getAttribute('data-color') === colorKey;
                sw.classList.toggle('active', active);
                sw.setAttribute('aria-pressed', active ? 'true' : 'false');
            });
        }

        if (openBtn) {
            openBtn.addEventListener('click', function () {
                var willOpen = panel.classList.contains('tag-picker-hidden');
                setPanelOpen(willOpen);
            });
        }

        if (closeBtn) {
            closeBtn.addEventListener('click', function () {
                setPanelOpen(false);
            });
        }

        document.addEventListener('keydown', function (ev) {
            if (ev.key === 'Escape' && panel && !panel.classList.contains('tag-picker-hidden')) {
                setPanelOpen(false);
            }
        });

        document.addEventListener('click', function (ev) {
            if (!panel || panel.classList.contains('tag-picker-hidden')) return;
            if (!section.contains(ev.target)) {
                setPanelOpen(false);
            }
        });

        if (groupsContainer) {
            groupsContainer.addEventListener('click', function (ev) {
                var btn = ev.target.closest('.tag-picker-btn');
                if (!btn) return;
                var tagId = btn.getAttribute('data-tag-id');
                btn.disabled = true;

                postAjax(ajaxUrl, {
                    action: 'attach',
                    id_chanson: chansonId,
                    id_tag: tagId
                }).then(function (json) {
                    appendAttachedTag(json.tag);
                    removePickerButton(json.tag.id);
                    notify('success', json.message || 'Tag ajouté.');
                }).catch(function (err) {
                    btn.disabled = false;
                    notify('error', err.message);
                });
            });
        }

        if (tagsList) {
            tagsList.addEventListener('click', function (ev) {
                var removeBtn = ev.target.closest('.tag-pill-remove');
                if (!removeBtn) return;
                ev.preventDefault();
                ev.stopPropagation();

                var tagId = removeBtn.getAttribute('data-tag-id');
                var tagName = removeBtn.getAttribute('data-tag-name') || '';
                if (!window.confirm('Retirer le tag « ' + tagName + ' » de cette chanson ?')) {
                    return;
                }

                removeBtn.disabled = true;
                postAjax(ajaxUrl, {
                    action: 'detach',
                    id_chanson: chansonId,
                    id_tag: tagId
                }).then(function (json) {
                    var wrapper = removeBtn.closest('.tag-pill-wrapper');
                    if (wrapper && wrapper.parentNode) {
                        var fallbackTag = {
                            id: wrapper.getAttribute('data-tag-id'),
                            nom: wrapper.getAttribute('data-tag-name'),
                            slug: wrapper.getAttribute('data-tag-slug'),
                            categorie: wrapper.getAttribute('data-tag-category'),
                            couleur: wrapper.getAttribute('data-tag-color')
                        };
                        wrapper.parentNode.removeChild(wrapper);
                        addPickerButton(json.tag || fallbackTag);
                    }
                    refreshEmptyStates();
                    notify('info', json.message || 'Tag retiré.');
                }).catch(function (err) {
                    removeBtn.disabled = false;
                    notify('error', err.message);
                });
            });
        }

        if (swatchesContainer) {
            swatchesContainer.addEventListener('click', function (ev) {
                var sw = ev.target.closest('.tag-swatch-btn');
                if (!sw) return;
                selectSwatch(sw.getAttribute('data-color'));
            });
        }

        if (quickCategory) {
            quickCategory.addEventListener('change', function () {
                var defColor = defaultColors[quickCategory.value];
                if (defColor) {
                    selectSwatch(defColor);
                }
            });
        }

        if (quickForm) {
            quickForm.addEventListener('submit', function (ev) {
                ev.preventDefault();
                var nom = quickName ? quickName.value.trim() : '';
                if (!nom) return;

                var submitBtn = document.getElementById('btn-create-attach-tag');
                if (submitBtn) submitBtn.disabled = true;

                postAjax(ajaxUrl, {
                    action: 'create',
                    id_chanson: chansonId,
                    nom: nom,
                    categorie: quickCategory ? quickCategory.value : 'Thème',
                    couleur: quickColor ? quickColor.value : 'rose'
                }).then(function (json) {
                    if (json.tag) {
                        appendAttachedTag(json.tag);
                        removePickerButton(json.tag.id);
                    }
                    if (quickName) quickName.value = '';
                    notify('success', json.message || 'Tag créé et ajouté.');
                }).catch(function (err) {
                    notify('error', err.message);
                }).finally(function () {
                    if (submitBtn) submitBtn.disabled = false;
                });
            });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initChansonTags);
    } else {
        initChansonTags();
    }
})();
