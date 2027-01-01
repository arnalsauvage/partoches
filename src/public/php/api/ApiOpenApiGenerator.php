<?php
/**
 * SERVICE : ApiOpenApiGenerator
 * Génère le contrat OpenAPI 3.1.0 public de l'API REST v1 Partoches (RG-53).
 * Découvrable directement par les agents IA, outils MCP, n8n et scripts homelab.
 */

class ApiOpenApiGenerator
{
    public static function generate(string $baseUrl, string $siteTitle = 'Partoches'): array
    {
        $cleanBase = rtrim(trim($baseUrl), '/');
        if ($cleanBase === '') {
            $cleanBase = 'http://127.0.0.1';
        }
        $auth = [['BearerAuth' => []], ['ApiKeyHeader' => []]];

        return [
            'openapi' => '3.1.0',
            'info'    => [
                'title'       => "{$siteTitle} — API Homelab v1",
                'version'     => '1.0.0',
                'description' => 'API REST stateless authentifiée par clés API préfixées (`ptk_*`) avec scopes granulaires, brouillon par défaut à la création, audit NDJSON et rate limit.',
            ],
            'servers' => [
                ['url' => $cleanBase . '/api/v1'],
            ],
            'components' => [
                'securitySchemes' => [
                    'BearerAuth' => [
                        'type'         => 'http',
                        'scheme'       => 'bearer',
                        'bearerFormat' => 'ptk_<8hex>_<48hex>',
                    ],
                    'ApiKeyHeader' => [
                        'type' => 'apiKey',
                        'in'   => 'header',
                        'name' => 'X-API-Key',
                    ],
                ],
                'schemas' => [
                    'SongCreate' => [
                        'type'       => 'object',
                        'required'   => ['title'],
                        'properties' => [
                            'title'          => ['type' => 'string'],
                            'artist'         => ['type' => 'string'],
                            'year'           => ['type' => 'integer'],
                            'tempo'          => ['type' => 'integer'],
                            'time_signature' => ['type' => 'string'],
                            'pulsation'      => ['type' => 'string'],
                            'key'            => ['type' => 'string'],
                            'original_key'   => ['type' => 'string'],
                            'published'      => ['type' => 'boolean', 'default' => false],
                        ],
                    ],
                    'SongPublishComposite' => [
                        'type'       => 'object',
                        'properties' => [
                            'song_id'        => ['type' => 'integer'],
                            'title'          => ['type' => 'string'],
                            'artist'         => ['type' => 'string'],
                            'key'            => ['type' => 'string'],
                            'tempo'          => ['type' => 'integer'],
                            'year'           => ['type' => 'integer'],
                            'published'      => ['type' => 'boolean', 'default' => false],
                            'crd_content'    => ['type' => 'string'],
                            'crd_filename'   => ['type' => 'string'],
                            'pdf_base64'     => ['type' => 'string'],
                            'pdf_filename'   => ['type' => 'string'],
                            'cover_base64'   => ['type' => 'string'],
                            'cover_filename' => ['type' => 'string'],
                            'tags'           => ['type' => 'array', 'items' => ['type' => 'string']],
                            'links'          => ['type' => 'array', 'items' => ['type' => 'object']],
                        ],
                    ],
                    'DocumentUploadJson' => [
                        'type'       => 'object',
                        'required'   => ['filename'],
                        'properties' => [
                            'filename'       => ['type' => 'string'],
                            'content'        => ['type' => 'string', 'description' => 'Contenu texte (ex. .crd)'],
                            'content_base64' => ['type' => 'string', 'description' => 'Contenu binaire encodé en Base64 (ex. .pdf, image, .mp3)'],
                            'set_as_cover'   => ['type' => 'boolean', 'default' => true],
                        ],
                    ],
                ],
            ],
            'paths' => [
                '/openapi.json' => [
                    'get' => [
                        'summary'   => 'Schéma OpenAPI 3.1.0 (public)',
                        'responses' => ['200' => ['description' => 'Document OpenAPI JSON']],
                    ],
                ],
                '/ping' => [
                    'get' => [
                        'summary'   => 'Tester une clé API et inspecter ses scopes',
                        'security'  => $auth,
                        'responses' => ['200' => ['description' => 'Clé valide'], '401' => ['description' => 'Clé invalide']],
                    ],
                ],
                '/songs' => [
                    'get' => [
                        'summary'     => 'Rechercher/lister les chansons (scope: catalog:read)',
                        'security'    => $auth,
                        'parameters'  => [
                            ['name' => 'q', 'in' => 'query', 'schema' => ['type' => 'string']],
                            ['name' => 'artist', 'in' => 'query', 'schema' => ['type' => 'string']],
                            ['name' => 'key', 'in' => 'query', 'schema' => ['type' => 'string']],
                            ['name' => 'tag', 'in' => 'query', 'schema' => ['type' => 'string']],
                            ['name' => 'published', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => ['0', '1', 'all']]],
                            ['name' => 'sort', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => ['id', 'nom', 'date', 'hits', 'annee', 'tempo']]],
                            ['name' => 'order', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => ['asc', 'desc']]],
                            ['name' => 'limit', 'in' => 'query', 'schema' => ['type' => 'integer', 'default' => 50]],
                            ['name' => 'offset', 'in' => 'query', 'schema' => ['type' => 'integer', 'default' => 0]],
                        ],
                        'responses' => ['200' => ['description' => 'Liste paginée']],
                    ],
                    'post' => [
                        'summary'     => 'Créer une chanson en brouillon par défaut (scope: songs:write)',
                        'security'    => $auth,
                        'requestBody' => ['content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/SongCreate']]]],
                        'responses'   => ['201' => ['description' => 'Chanson créée']],
                    ],
                ],
                '/songs/publish' => [
                    'post' => [
                        'summary'     => 'Upsert atomique chanson + .crd + .pdf + pochette + tags + liens (scopes: songs:write, documents:write)',
                        'security'    => $auth,
                        'requestBody' => ['content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/SongPublishComposite']]]],
                        'responses'   => ['200' => ['description' => 'Chanson mise à jour'], '201' => ['description' => 'Chanson créée']],
                    ],
                ],
                '/songs/{id}' => [
                    'get' => [
                        'summary'    => 'Détail complet d\'une chanson (scope: catalog:read)',
                        'security'   => $auth,
                        'parameters' => [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']]],
                        'responses'  => ['200' => ['description' => 'Fiche chanson'], '404' => ['description' => 'Introuvable']],
                    ],
                    'patch' => [
                        'summary'    => 'Mettre à jour partiellement une chanson (scope: songs:write)',
                        'security'   => $auth,
                        'parameters' => [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']]],
                        'responses'  => ['200' => ['description' => 'Chanson mise à jour']],
                    ],
                    'delete' => [
                        'summary'    => 'Supprimer définitivement une chanson (scope: songs:delete)',
                        'security'   => $auth,
                        'parameters' => [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']]],
                        'responses'  => ['200' => ['description' => 'Chanson supprimée'], '403' => ['description' => 'Scope songs:delete manquant']],
                    ],
                ],
                '/songs/{id}/documents' => [
                    'get' => [
                        'summary'    => 'Lister les documents d\'une chanson (scope: catalog:read)',
                        'security'   => $auth,
                        'parameters' => [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']]],
                        'responses'  => ['200' => ['description' => 'Liste des documents']],
                    ],
                    'post' => [
                        'summary'     => 'Déposer un document versionné (-vN) en multipart ou JSON (scope: documents:write)',
                        'security'    => $auth,
                        'parameters'  => [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']]],
                        'requestBody' => ['content' => [
                            'application/json'    => ['schema' => ['$ref' => '#/components/schemas/DocumentUploadJson']],
                            'multipart/form-data' => ['schema' => ['type' => 'object', 'properties' => ['file' => ['type' => 'string', 'format' => 'binary']]]],
                        ]],
                        'responses' => ['200' => ['description' => 'Nouvelle version déposée'], '201' => ['description' => 'Document créé']],
                    ],
                ],
                '/documents/{docId}/download' => [
                    'get' => [
                        'summary'    => 'Télécharger un document (scope: catalog:read ; audio:read requis pour fichiers audio)',
                        'security'   => $auth,
                        'parameters' => [['name' => 'docId', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']]],
                        'responses'  => ['200' => ['description' => 'Flux binaire'], '403' => ['description' => 'Scope audio:read manquant']],
                    ],
                ],
                '/tags' => [
                    'get'  => ['summary' => 'Lister les tags (scope: catalog:read)', 'security' => $auth, 'responses' => ['200' => ['description' => 'Liste des tags']]],
                    'post' => ['summary' => 'Créer un tag (scope: tags:write)', 'security' => $auth, 'responses' => ['201' => ['description' => 'Tag créé']]],
                ],
                '/songs/{id}/tags' => [
                    'post' => [
                        'summary'    => 'Attacher un tag à une chanson (scope: tags:write)',
                        'security'   => $auth,
                        'parameters' => [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']]],
                        'responses'  => ['200' => ['description' => 'Tag attaché']],
                    ],
                ],
                '/songs/{id}/tags/{tagId}' => [
                    'delete' => [
                        'summary'    => 'Détacher un tag d\'une chanson (scope: tags:write)',
                        'security'   => $auth,
                        'parameters' => [
                            ['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']],
                            ['name' => 'tagId', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']],
                        ],
                        'responses' => ['200' => ['description' => 'Tag détaché']],
                    ],
                ],
                '/playlists' => [
                    'get'  => ['summary' => 'Lister les playlists (scope: catalog:read)', 'security' => $auth, 'responses' => ['200' => ['description' => 'Liste des playlists']]],
                    'post' => ['summary' => 'Créer une playlist (scope: playlists:write)', 'security' => $auth, 'responses' => ['201' => ['description' => 'Playlist créée']]],
                ],
                '/playlists/{id}' => [
                    'get' => [
                        'summary'    => 'Détail d\'une playlist et ses morceaux (scope: catalog:read)',
                        'security'   => $auth,
                        'parameters' => [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']]],
                        'responses'  => ['200' => ['description' => 'Détail playlist']],
                    ],
                ],
                '/playlists/{id}/songs' => [
                    'post' => [
                        'summary'    => 'Ajouter un morceau à une playlist (scope: playlists:write)',
                        'security'   => $auth,
                        'parameters' => [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']]],
                        'responses'  => ['201' => ['description' => 'Morceau ajouté']],
                    ],
                ],
                '/playlists/{id}/songs/{songId}' => [
                    'delete' => [
                        'summary'    => 'Retirer un morceau d\'une playlist (scope: playlists:write)',
                        'security'   => $auth,
                        'parameters' => [
                            ['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']],
                            ['name' => 'songId', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']],
                        ],
                        'responses' => ['200' => ['description' => 'Morceau retiré']],
                    ],
                ],
                '/songs/{id}/links' => [
                    'get' => [
                        'summary'    => 'Lister les liens externes d\'une chanson (scope: catalog:read)',
                        'security'   => $auth,
                        'parameters' => [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']]],
                        'responses'  => ['200' => ['description' => 'Liste des liens']],
                    ],
                    'post' => [
                        'summary'    => 'Ajouter ou mettre à jour un lien externe (scope: links:write)',
                        'security'   => $auth,
                        'parameters' => [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']]],
                        'responses'  => ['201' => ['description' => 'Lien ajouté']],
                    ],
                ],
                '/songs/{id}/links/{linkId}' => [
                    'delete' => [
                        'summary'    => 'Supprimer un lien externe (scope: links:write)',
                        'security'   => $auth,
                        'parameters' => [
                            ['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']],
                            ['name' => 'linkId', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']],
                        ],
                        'responses' => ['200' => ['description' => 'Lien supprimé']],
                    ],
                ],
                '/songbooks' => [
                    'get' => ['summary' => 'Lister les songbooks (scope: catalog:read)', 'security' => $auth, 'responses' => ['200' => ['description' => 'Liste des songbooks']]],
                ],
                '/songbooks/{id}' => [
                    'get' => [
                        'summary'    => 'Détail ordonné d\'un songbook (scope: catalog:read)',
                        'security'   => $auth,
                        'parameters' => [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']]],
                        'responses'  => ['200' => ['description' => 'Détail songbook']],
                    ],
                ],
            ],
        ];
    }
}
