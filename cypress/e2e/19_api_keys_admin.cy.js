describe('19 - Tests E2E Clés API Homelab & API REST v1 (US-097)', () => {
  const keyName = `CypressAPI_${String(Date.now()).slice(-6)}`;
  let createdKeyId = null;
  let rawKey = null;

  after(() => {
    if (createdKeyId) {
      cy.request({
        method: 'POST',
        url: '/php/navigation/login.php',
        form: true,
        body: { user: 'admin', pass: 'kazoo' },
        failOnStatusCode: false,
      });
      cy.request({
        method: 'POST',
        url: '/php/admin/params.php',
        form: true,
        body: { action: 'api_key_delete', id: createdKeyId },
        failOnStatusCode: false,
      });
      createdKeyId = null;
    }
  });

  it('Gère le cycle complet d\'une clé API depuis l\'onglet Clés API et teste /api/v1/', () => {
    cy.login('admin', 'kazoo');
    cy.visit('/php/admin/params.php');

    // Ouvrir l'onglet Clés API
    cy.get('.tab-dj[data-target="dj-api-keys"]').should('be.visible').click();
    cy.get('#dj-api-keys').should('be.visible');
    cy.get('#apiKeySecretBox').should('not.be.visible');

    // Choisir le preset Script / Éditeur
    cy.get('.api-preset-btn[data-preset="editor"]').click();
    cy.get('#api-scope-catalog-read').should('be.checked');
    cy.get('#api-scope-documents-write').should('be.checked');
    cy.get('#api-scope-songs-delete').should('not.be.checked');

    // Nommer et générer la clé
    cy.get('#apiKeyNameInput').clear().type(keyName);
    cy.intercept('POST', '**/params.php').as('apiKeyAction');
    cy.get('#btnCreateApiKey').click();

    cy.wait('@apiKeyAction').then((interception) => {
      expect(interception.response.statusCode).to.eq(201);
      expect(interception.response.body.ok).to.eq(true);
      createdKeyId = interception.response.body.key.id;
      rawKey = interception.response.body.raw_key;
      expect(rawKey).to.match(/^ptk_[a-f0-9]{8}_[a-f0-9]{48}$/);
    }).then(() => {
      // Boîte d'affichage unique visible
      cy.get('#apiKeySecretBox').should('be.visible');
      cy.get('#apiKeySecretValue').should('have.value', rawKey);
      cy.get('#apiKeyCurlValue').invoke('val').should('include', rawKey);

      // Présence dans le tableau
      cy.get('#apiKeysTableBody').should('contain', keyName).and('contain', 'Active');

      // Appel réel /api/v1/ping (200) et /api/v1/songs (200)
      cy.request({
        method: 'GET',
        url: '/api/v1/ping',
        headers: { Authorization: `Bearer ${rawKey}` },
      }).then((resp) => {
        expect(resp.status).to.eq(200);
        expect(resp.body.success).to.eq(true);
        expect(resp.body.key.name).to.eq(keyName);
      });

      cy.request({
        method: 'GET',
        url: '/api/v1/songs',
        headers: { 'X-API-Key': rawKey },
      }).then((resp) => {
        expect(resp.status).to.eq(200);
        expect(resp.body.success).to.eq(true);
      });

      // Désactivation via le tableau -> /api/v1/ping retourne 401
      cy.get(`#apiKeysTableBody .btn-toggle-api-key[data-id="${createdKeyId}"]`).click();
      cy.wait('@apiKeyAction').its('response.statusCode').should('eq', 200);
      cy.get('#apiKeysTableBody').should('contain', 'Désactivée');

      cy.request({
        method: 'GET',
        url: '/api/v1/ping',
        headers: { Authorization: `Bearer ${rawKey}` },
        failOnStatusCode: false,
      }).then((resp) => {
        expect(resp.status).to.eq(401);
      });

      // Réactivation -> /api/v1/ping retourne 200
      cy.get(`#apiKeysTableBody .btn-toggle-api-key[data-id="${createdKeyId}"]`).click();
      cy.wait('@apiKeyAction').its('response.statusCode').should('eq', 200);
      cy.request({
        method: 'GET',
        url: '/api/v1/ping',
        headers: { Authorization: `Bearer ${rawKey}` },
      }).then((resp) => {
        expect(resp.status).to.eq(200);
      });

      // Révocation définitive (confirmation native acceptée automatiquement par Cypress)
      cy.on('window:confirm', () => true);
      cy.get(`#apiKeysTableBody .btn-delete-api-key[data-id="${createdKeyId}"]`).click();
      cy.wait('@apiKeyAction').its('response.statusCode').should('eq', 200);
      cy.get('#apiKeysTableBody').should('not.contain', keyName);
      createdKeyId = null;
    });
  });
});
