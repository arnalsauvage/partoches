describe('18 - Tests E2E Système de Tags pastel & Vue Playlist Auto (US-096)', () => {
  const shortTs = String(Date.now()).slice(-8);
  const tagNameInitial = `TagE2E_${shortTs}`;
  const tagNameRenamed = `TagRen_${shortTs}`;
  const quickTagName = `Quick_${shortTs}`;
  const testSongName = `SongTag_${shortTs}`;

  let chansonId = null;
  const createdTagIds = [];

  function trackTagId(id) {
    const num = Number(id);
    if (num > 0 && !createdTagIds.includes(num)) {
      createdTagIds.push(num);
    }
  }

  after(() => {
    // Nettoyage défensif garanti même si un test intermédiaire échoue
    if (chansonId || createdTagIds.length > 0) {
      cy.request({
        method: 'POST',
        url: '/php/navigation/login.php',
        form: true,
        body: { user: 'admin', pass: 'kazoo' },
        failOnStatusCode: false,
      });

      if (chansonId) {
        cy.request({
          method: 'GET',
          url: `/php/chanson/chanson_post.php?id=${chansonId}&mode=SUPPR&smoke_test=1`,
          failOnStatusCode: false,
        });
        chansonId = null;
      }

      createdTagIds.forEach((tagId) => {
        cy.request({
          method: 'POST',
          url: '/php/tag/tag_ajax.php',
          form: true,
          body: { action: 'delete', id: tagId },
          failOnStatusCode: false,
        });
      });
    }
  });

  it('1. Exploration, création, renommage et couleur pastel sur tag_liste.php (Admin)', () => {
    cy.login('admin', 'kazoo');
    cy.visit('/php/tag/tag_liste.php');

    // 3 catégories présentes
    cy.get('.tag-category-title').should('have.length', 3);
    ['Style', 'Thème', 'Sélection'].forEach((cat) => {
      cy.contains('.tag-category-title', cat).should('be.visible');
    });

    // 9 tags pré-installés présents
    [
      'bossa',
      'rock',
      'slow',
      'cœurs brisés',
      'queer',
      'engagé',
      'écolo',
      'chanson française',
      'bestof2026',
    ].forEach((tagLabel) => {
      cy.contains('.tag-cloud-name', tagLabel).should('be.visible');
    });

    // Création d'un tag temporaire dans Sélection avec couleur pastel pêche
    cy.get('#create-tag-nom').clear().type(tagNameInitial);
    cy.get('#create-tag-categorie').select('Sélection');
    cy.get('#create-tag-swatches .tag-swatch-btn[data-color="peche"]').click();
    cy.get('#create-tag-preview')
      .should('have.class', 'tag-color-peche')
      .and('contain', tagNameInitial);

    cy.intercept('POST', '**/tag_ajax.php').as('createTag');
    cy.get('#btn-admin-create-tag').click();
    cy.wait('@createTag').then((interception) => {
      expect(interception.response.statusCode).to.eq(201);
      expect(interception.response.body.ok).to.eq(true);
      trackTagId(interception.response.body.tag.id);
    });

    cy.url().should('include', '/php/tag/tag_liste.php');
    cy.contains('.tag-category-card', 'Sélection')
      .find('.tag-cloud-btn.tag-color-peche')
      .should('contain', tagNameInitial);

    // Renommage + changement catégorie (Style) + couleur pastel menthe
    cy.get(`.btn-edit-tag[data-tag-name="${tagNameInitial}"]`).click();
    cy.get('#editTagModal').should('be.visible');
    cy.get('#edit-tag-nom').clear().type(tagNameRenamed);
    cy.get('#edit-tag-categorie').select('Style');
    cy.get('#edit-tag-swatches .tag-swatch-btn[data-color="menthe"]').click();
    cy.get('#edit-tag-preview')
      .should('have.class', 'tag-color-menthe')
      .and('contain', tagNameRenamed);

    cy.intercept('POST', '**/tag_ajax.php').as('updateTag');
    cy.get('#btn-save-edit-tag').click();
    cy.wait('@updateTag').then((interception) => {
      expect(interception.response.statusCode).to.eq(200);
      expect(interception.response.body.ok).to.eq(true);
    });

    cy.url().should('include', '/php/tag/tag_liste.php');
    cy.contains('.tag-category-card', 'Style')
      .find('.tag-cloud-btn.tag-color-menthe')
      .should('contain', tagNameRenamed);
    cy.get('body').should('not.contain', tagNameInitial);
  });

  it('2. Fiche chanson : ajout 2 clics, création à la volée, playlist auto et retrait confirmé', () => {
    cy.login('admin', 'kazoo');

    // Crée une chanson temporaire publiée pour ne pas modifier le catalogue existant
    cy.visit('/php/chanson/chanson_form.php');
    cy.get('#fnom').should('be.visible').clear().type(testSongName);
    cy.get('#finterprete').clear().type('Artiste E2E');
    cy.get('#fannee').clear().type('2026');
    cy.get('#fpublication').check({ force: true });
    cy.get('#btn-valider-chanson').click();

    cy.url().should('include', 'chanson_form.php?id=');
    cy.location('search').then((search) => {
      const params = new URLSearchParams(search);
      chansonId = params.get('id');
      expect(chansonId).to.not.be.null;
      expect(Number(chansonId)).to.be.greaterThan(0);

      cy.visit(`/php/chanson/chanson_voir.php?id=${chansonId}`);
    });

    // Ajout en 2 clics : clic 1 (+ Ajouter un tag) -> clic 2 (bossa)
    cy.get('#btn-open-tag-picker').click();
    cy.get('#tag-picker-panel').should('be.visible');

    cy.intercept('POST', '**/tag_ajax.php').as('attachTag');
    cy.get('.tag-picker-btn[data-tag-slug="bossa"]').click();
    cy.wait('@attachTag').then((interception) => {
      expect(interception.response.statusCode).to.eq(200);
      expect(interception.response.body.ok).to.eq(true);
    });

    cy.get('#chanson-tags-list .tag-pill-wrapper[data-tag-slug="bossa"]')
      .should('be.visible')
      .and('have.class', 'tag-color-menthe');
    cy.get('#tag-picker-groups .tag-picker-btn[data-tag-slug="bossa"]').should('not.exist');

    // Création rapide à la volée avec catégorie Thème et couleur pastel lilas
    cy.get('#quick-tag-name').clear().type(quickTagName);
    cy.get('#quick-tag-category').select('Thème');
    cy.get('#quick-tag-swatches .tag-swatch-btn[data-color="lilas"]').click();

    cy.intercept('POST', '**/tag_ajax.php').as('quickCreateTag');
    cy.get('#btn-create-attach-tag').click();
    cy.wait('@quickCreateTag').then((interception) => {
      expect(interception.response.statusCode).to.eq(201);
      expect(interception.response.body.ok).to.eq(true);
      expect(interception.response.body.attached).to.eq(true);
      trackTagId(interception.response.body.tag.id);
    });

    cy.get('#chanson-tags-list .tag-pill-wrapper.tag-color-lilas')
      .should('be.visible')
      .and('contain', quickTagName);

    // Clic sur le badge bossa -> vue playlist automatique
    cy.get('#chanson-tags-list .tag-pill-wrapper[data-tag-slug="bossa"] .tag-pill-link').click();
    cy.url().should('include', '/php/playlist/playlist_voir.php?tag=bossa');
    cy.get('body').should('contain', 'Playlist automatique');
    cy.get('body').should('contain', testSongName);

    // Tri BPM sur la playlist automatique
    cy.visit('/php/playlist/playlist_voir.php?tag=bossa&tri=bpm');
    cy.get('body').should('contain', 'Tempo (BPM)');
    cy.get('body').should('contain', testSongName);

    // Retrait de bossa : d'abord annulation confirmation, puis confirmation effective
    cy.then(() => {
      cy.visit(`/php/chanson/chanson_voir.php?id=${chansonId}`);
    });

    const confirmDecisions = [false, true];
    cy.on('window:confirm', (msg) => {
      expect(msg).to.include('bossa');
      return confirmDecisions.shift();
    });

    cy.get('#chanson-tags-list .tag-pill-wrapper[data-tag-slug="bossa"] .tag-pill-remove')
      .click({ force: true });
    cy.get('#chanson-tags-list .tag-pill-wrapper[data-tag-slug="bossa"]').should('exist');

    cy.intercept('POST', '**/tag_ajax.php').as('detachTag');
    cy.get('#chanson-tags-list .tag-pill-wrapper[data-tag-slug="bossa"] .tag-pill-remove')
      .click({ force: true });
    cy.wait('@detachTag').then((interception) => {
      expect(interception.response.statusCode).to.eq(200);
      expect(interception.response.body.ok).to.eq(true);
    });

    cy.get('#chanson-tags-list .tag-pill-wrapper[data-tag-slug="bossa"]').should('not.exist');
    cy.get('#btn-open-tag-picker').click();
    cy.get('#tag-picker-groups .tag-picker-btn[data-tag-slug="bossa"]').should('exist');
  });

  it('3. Barre Explorer par Tags, lien chanson_liste et restrictions Invité', () => {
    // Barre Explorer par Tags sur playlist_liste.php
    cy.visit('/php/playlist/playlist_liste.php');
    cy.get('.tag-explorer-bar').should('be.visible').and('contain', 'bossa');
    cy.get('.tag-explorer-bar a[href="playlist_voir.php?tag=bossa"]').click();
    cy.url().should('include', '/php/playlist/playlist_voir.php?tag=bossa');

    // Lien Tags sur chanson_liste.php
    cy.visit('/php/chanson/chanson_liste.php?razFiltres=1');
    cy.get('a[href="../tag/tag_liste.php"]').should('be.visible');

    // Déconnexion -> vérification lecture seule Invité
    cy.visit('/php/navigation/login.php?logoff=1');
    cy.get('#afficherPopup').should('exist');

    cy.then(() => {
      cy.visit(`/php/chanson/chanson_voir.php?id=${chansonId}`);
    });
    cy.get('#chanson-tags-list .tag-pill-link').should('contain', quickTagName);
    cy.get('#btn-open-tag-picker').should('not.exist');
    cy.get('.tag-pill-remove').should('not.exist');

    cy.visit('/php/tag/tag_liste.php');
    cy.contains('.tag-cloud-name', 'bossa').should('be.visible');
    cy.get('#form-admin-create-tag').should('not.exist');
    cy.get('.btn-edit-tag').should('not.exist');
    cy.get('.btn-delete-tag').should('not.exist');
  });

  it('4. Suppression Admin UI des tags temporaires et nettoyage de la chanson', () => {
    cy.login('admin', 'kazoo');
    cy.visit('/php/tag/tag_liste.php');

    const deleteConfirms = [
      (msg) => expect(msg).to.include(tagNameRenamed),
      (msg) => {
        expect(msg).to.include(quickTagName);
        expect(msg).to.include('chanson');
      },
    ];
    cy.on('window:confirm', (msg) => {
      const check = deleteConfirms.shift();
      if (check) check(msg);
      return true;
    });

    // Suppression de TagRen_<ts>
    cy.intercept('POST', '**/tag_ajax.php').as('deleteTag1');
    cy.get(`.btn-delete-tag[data-tag-name="${tagNameRenamed}"]`).click();
    cy.wait('@deleteTag1').then((interception) => {
      expect(interception.response.statusCode).to.eq(200);
      expect(interception.response.body.ok).to.eq(true);
    });
    cy.url().should('include', '/php/tag/tag_liste.php');
    cy.get('body').should('not.contain', tagNameRenamed);

    // Suppression de Quick_<ts> (mentionne la chanson associée dans la confirmation)
    cy.intercept('POST', '**/tag_ajax.php').as('deleteTag2');
    cy.get(`.btn-delete-tag[data-tag-name="${quickTagName}"]`).click();
    cy.wait('@deleteTag2').then((interception) => {
      expect(interception.response.statusCode).to.eq(200);
      expect(interception.response.body.ok).to.eq(true);
    });
    cy.url().should('include', '/php/tag/tag_liste.php');
    cy.get('body').should('not.contain', quickTagName);
    createdTagIds.length = 0;

    // Suppression de la chanson temporaire
    if (chansonId) {
      cy.visit(`/php/chanson/chanson_post.php?id=${chansonId}&mode=SUPPR&smoke_test=1`);
      cy.visit('/php/chanson/chanson_liste.php?razFiltres=1');
      cy.get('body').should('not.contain', testSongName);
      chansonId = null;
    }
  });
});
