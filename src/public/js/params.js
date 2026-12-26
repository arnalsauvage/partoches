/**
 * PAGE : params.js
 * Logique interactive pour l'administration (paramsEdit.php)
 */

$(document).ready(function(){
    // --- GESTION DES ONGLETS ---
    $('.tab-dj').on('click', function(){
        var target = $(this).data('target');
        $('.tab-dj').removeClass('active');
        $(this).addClass('active');
        $('.pane-dj').removeClass('active');
        $('#' + target).addClass('active');
    });

    // --- TOGGLE MOT DE PASSE ---
    $('.btn-toggle-pwd').click(function(){
        var i = $('#' + $(this).data('target'));
        i.attr('type', i.attr('type') === 'password' ? 'text' : 'password');
        $(this).find('span').toggleClass('glyphicon-eye-open glyphicon-eye-close');
    });

    // --- LECTURE DES LOGS ---
    $('.item-log-dj').click(function(e){
        e.preventDefault();
        var f = $(this).data('file');
        $('.item-log-dj').removeClass('active');
        $(this).addClass('active');
        
        $('#log-view-dj').html('<div class="log-loading-indicator"><span class="glyphicon glyphicon-refresh spin"></span> Lecture...</div>');
        
        $.post('', {action: 'lecture_log', fichier: f}, function(d){ 
            $('#log-view-dj').html(d); 
        });
    });

    // --- CONSOLE SQL ---
    $('#btnRunSqlDj').click(function(){
        $('#sqlResDj').html('Exécution...');
        $.post('', {action: 'execute_sql', sql: $('#sqlQueryDj').val()}, function(d){ 
            $('#sqlResDj').html(d); 
        });
    });

    // --- SAUVEGARDE GLOBALE ZIP ---
    $('#btnBackupZip').on('click', function(e){
        if (!confirm('Voulez-vous générer et télécharger la sauvegarde complète de Partoches (Base de données + Fichiers + Configuration) ?\n\nSelon la taille des médias, la création du ZIP peut prendre 10 à 30 secondes.')) {
            e.preventDefault();
            return false;
        }
        var $btn = $(this);
        var oldHtml = $btn.html();
        $btn.addClass('disabled').html('<span class="glyphicon glyphicon-refresh spin"></span> Création du ZIP en cours...');
        setTimeout(function(){
            $btn.removeClass('disabled').html(oldHtml);
        }, 12000);
    });

    // --- EXPORT BDD ---
    $(document).on('click', '#btnExportDb', function(e){
        e.preventDefault();
        
        if (!confirm('Voulez-vous exporter et télécharger une sauvegarde compressée de la base de données ?')) return;
        
        var btn = $(this);
        var oldHtml = btn.html();
        btn.prop('disabled', true).html('<span class="glyphicon glyphicon-refresh spin"></span> Export en cours...');
        
        // On utilise un formulaire temporaire pour forcer le téléchargement
        var form = $('<form>', {
            action: window.location.href,
            method: 'POST'
        });
        
        form.append($('<input>', {
            name: 'action',
            value: 'export_db',
            type: 'hidden'
        }));
        
        $('body').append(form);
        form.submit();
        form.remove();
        
        // On remet le bouton après un petit délai
        setTimeout(function(){
            btn.prop('disabled', false).html(oldHtml);
        }, 5000);
    });

    // --- RÉGÉNÉRATION MÉDIAS ---
    $('#btnRegenMedias').click(function(){
        if (!confirm('Voulez-vous vraiment régénérer tout le catalogue des médias ? Cela va reconstruire la table d\'indexation des morceaux.')) return;
        var btn = $(this);
        var oldHtml = btn.html();
        btn.prop('disabled', true).html('<span class="glyphicon glyphicon-refresh spin"></span> Régénération...');
        $.post('', {action: 'regenere_medias'}, function(d){
            toastr.success(d);
            btn.prop('disabled', false).html(oldHtml);
        });
    });

    // --- RÉGÉNÉRATION VIGNETTES ---
    $(document).on('click', '#btnRegenVignettes', function(){
        if (!confirm('Voulez-vous générer toutes les miniatures WebP manquantes ? Cela peut prendre quelques instants.')) return;
        var btn = $(this);
        var oldHtml = btn.html();
        btn.prop('disabled', true).html('<span class="glyphicon glyphicon-refresh spin"></span> Traitement...');
        $.post('', {action: 'regenere_vignettes_all'}, function(d){
            toastr.success(d);
            btn.prop('disabled', false).html(oldHtml);
        });
    });

    // --- RÉGÉNÉRATION FAVICON DEPUIS LE LOGO ---
    $(document).on('click', '#btnRegenFavicon', function(){
        var btn = $(this);
        var oldHtml = btn.html();
        btn.prop('disabled', true).html('<span class="glyphicon glyphicon-refresh spin"></span> Génération...');
        $.post('', {action: 'regenere_favicon'}, function(res){
            if (res && res.ok) {
                toastr.success(res.message);
                $('#faviconPreviewImg').attr('src', res.url);
                $('#faviconSourceLabel').text('Personnalisée (data/site/favicon.png — hors Git)');
                $('link[rel="icon"]').attr('href', res.url).attr('type', 'image/png');
            } else {
                toastr.error((res && res.message) ? res.message : 'Erreur lors de la génération de la favicon.');
            }
            btn.prop('disabled', false).html(oldHtml);
        }, 'json').fail(function(xhr){
            var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Erreur technique lors de la génération de la favicon.';
            toastr.error(msg);
            btn.prop('disabled', false).html(oldHtml);
        });
    });

    // --- DIAGNOSTIC SYSTÈME ---
    $('#btnRunDiagDj').click(function(){
        $('#diagResDj').html('<div class="diag-loading-indicator"><span class="glyphicon glyphicon-refresh spin"></span> Analyse en cours...</div>');
        $.post('', {action: 'diagnostic_systeme'}, function(d){ 
            $('#diagResDj').html(d); 
        });
    });

    // --- MIGRATIONS BDD ---
    $(document).on('click', '#btnRunMigDj', function(){
        var btn = $(this);
        btn.prop('disabled', true).html('<span class="glyphicon glyphicon-refresh spin"></span> Migration en cours...');
        $.post('', {action: 'run_migrations'}, function(d){
            toastr.success(d);
            $('#btnRunDiagDj').click(); // On rafraîchit le diag pour voir les succès
        });
    });
});
