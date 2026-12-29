# Étendre le serveur MCP — filtre `g2rd_mcp_abilities`

Décision d'architecture et guide d'extension pour `classes/class-mcp-abilities.php`.

> La documentation utilisateur des outils vit dans `docs/mcp-server.md` (non versionné, cf. `.gitignore`). Ce fichier-ci ne couvre que la conception et la procédure d'enregistrement depuis un plugin.

Depuis la **1.38.0**, un plugin peut enregistrer ses propres outils MCP sans modification du thème. Le cas d'usage d'origine est le plugin `g2rd-facturation`, qui expose ses factures à un agent MCP.

## SDK `McpSdk::register()` (1.47.0) — la voie à suivre

Pour tout nouveau développement G2RD (thème enfant ou extension). Différences avec le filtre
écrit à la main : une écriture est **toujours** confirmée, l'exécution se fait sous le compte du
propriétaire du jeton avec la capacité vérifiée, les exceptions ne fuient pas, et une déclaration
incomplète n'est pas enregistrée.

À appeler au chargement du thème enfant ou de l'extension, protégé par `class_exists` :

```php
add_action(
    'after_setup_theme',
    static function (): void {
        if ( ! class_exists( '\G2RD\McpSdk' ) ) {
            return;
        }

        // Lecture : exécutée immédiatement.
        \G2RD\McpSdk::register(
            'g2rd_vbga-list-matches',
            [
                'description' => 'Lists the upcoming matches of a team.',
                'writes'      => false,
                'capability'  => 'edit_posts',
                'properties'  => [ 'team_id' => [ 'type' => 'integer', 'minimum' => 1 ] ],
                'required'    => [ 'team_id' ],
                'execute'     => static fn( array $args, int $user_id ): array => vbga_upcoming_matches( (int) $args['team_id'] ),
            ]
        );

        // Écriture : mise en file, confirmée par e-mail, puis exécutée.
        \G2RD\McpSdk::register(
            'g2rd_vbga-save-result',
            [
                'description' => 'Saves the result of a match (requires confirmation).',
                'writes'      => true,
                'risk'        => 1,
                'properties'  => [
                    'match_id' => [ 'type' => 'integer', 'minimum' => 1 ],
                    'score'    => [ 'type' => 'string' ],
                ],
                'required'    => [ 'match_id', 'score' ],
                'execute'     => static function ( array $args, int $user_id ) {
                    $match = vbga_get_match( (int) $args['match_id'] );
                    if ( ! $match ) {
                        return new \WP_Error( 'not_found', 'Match not found.' );
                    }

                    // Valider et assainir ici : le schéma ne vérifie que les types.
                    return vbga_save_result( $match, sanitize_text_field( $args['score'] ) );
                },
            ]
        );
    }
);
```

Règles : le jeton doit avoir la permission `ext.<nom>` (attribuable par l'API REST) ; un outil
tiers n'entre pas dans `g2rd_batch` ; `dry_run` et `idempotency_key` s'appliquent sans code.
Pas de retour arrière automatique : le prévoir dans un outil dédié si nécessaire.

## Pourquoi un filtre et pas un registre partagé

Le registre de `McpAbilities` est un tableau construit en dur dans le constructeur. Trois options se présentaient :

| Option | Verdict |
|--------|---------|
| Éditer le tableau du thème à chaque nouvel outil | **Rejetée.** Couple le cycle de release du thème à celui de chaque plugin. |
| Registre statique partagé (`McpAbilities::register()`) | **Rejetée.** Impose un ordre de chargement : un plugin chargé après la première instanciation du serveur arriverait trop tard, sans erreur visible. |
| **Filtre WordPress en fin de constructeur** | **Retenue.** Le point d'extension est réévalué à chaque instanciation, l'ordre de chargement des plugins n'a plus d'importance, et le mécanisme est celui que tout développeur WordPress connaît déjà. |

## Forme d'une entrée

Une entrée tierce reprend la forme d'une entrée du cœur (`name`, `description`, `required_scope`, `wp_capability`, `inputSchema`) et ajoute une clé **`callback`** contenant un appelable.

```php
add_filter(
    'g2rd_mcp_abilities',
    static function ( array $registry ): array {
        $registry['g2rd_invoice-total'] = [
            'name'           => 'g2rd_invoice-total',
            'description'    => 'Returns the total amount of an invoice.',
            'required_scope' => 'read_only',   // 'read_only' ou 'editor'
            'wp_capability'  => 'read',        // capability WordPress exigée
            'inputSchema'    => [
                'type'       => 'object',
                'properties' => [
                    'invoice_id' => [
                        'type'        => 'integer',
                        'description' => 'Invoice ID.',
                    ],
                ],
                'required'   => [ 'invoice_id' ],
            ],
            'callback'       => static function ( array $args, array $gate_result ): array {
                $total = g2rd_facturation_get_total( (int) ( $args['invoice_id'] ?? 0 ) );

                if ( null === $total ) {
                    return [
                        'content' => [ [ 'type' => 'text', 'text' => 'Facture introuvable.' ] ],
                        'isError' => true,
                    ];
                }

                return [
                    'content' => [ [ 'type' => 'text', 'text' => \wp_json_encode( [ 'total' => $total ] ) ] ],
                ];
            },
        ];

        return $registry;
    }
);
```

Le nom de l'outil doit rester unique et préfixé (`g2rd_…`), puisqu'il sert de clé dans le registre.

## Signature et retour du callback

Le callback reçoit deux arguments :

| Argument | Type | Contenu |
|----------|------|---------|
| `$args` | `array` | Les arguments de `tools/call`, déjà normalisés en tableau. |
| `$gate_result` | `array` | Le résultat d'autorisation : `user_id`, `token_id`, `scope`, `client_ip`… |

Il doit retourner une charge utile MCP :

```php
// Succès
[ 'content' => [ [ 'type' => 'text', 'text' => '…' ] ] ]

// Échec
[ 'content' => [ [ 'type' => 'text', 'text' => 'Message d’erreur' ] ], 'isError' => true ]
```

Le callback est invoqué directement depuis la variable, sans fonction d'appel dynamique : les closures, les chaînes et les tableaux `[ $objet, 'methode' ]` sont donc tous acceptés.

Un callback qui retourne autre chose qu'un tableau est converti en erreur d'outil par `call()`, plutôt que transmis tel quel au client MCP.

## Garde-fous

Le filtre est appliqué au registre déjà construit, puis chaque entrée est examinée. Sont **ignorées silencieusement** :

- toute entrée dont la clé existe déjà dans le registre du cœur — un plugin ne peut donc pas détourner `g2rd_delete-post` ni aucun autre outil natif ;
- toute entrée qui n'est pas un tableau, ou à laquelle il manque `name`, `description` ou `inputSchema` ;
- toute entrée sans `callback`, ou dont le `callback` n'est pas appelable.

Les champs de portée omis retombent sur des valeurs **restrictives** : `required_scope` vaut `read_only` et `wp_capability` vaut `manage_options`. Un oubli de déclaration ferme l'accès au lieu de l'ouvrir.

L'autorisation elle-même n'est pas déléguée : `McpServer` applique la `McpSecurityGate` sur `required_scope` et `wp_capability` **avant** d'appeler `call()`. Un outil tiers bénéficie donc du même contrôle de token, de portée, de capability, de limitation de débit et de journal d'audit que les outils du cœur.

`list_tools()` ne renvoie que `name`, `description` et `inputSchema` : ni le `callback` ni les champs de portée ne sont exposés dans la réponse `tools/list`.

## Chemin d'exécution du cœur : inchangé

`call()` teste la présence d'un `callback` avant son `switch`. Aucun outil du cœur n'en déclare — un test le vérifie explicitement (`McpAbilitiesFilterTest::test_no_core_tool_declares_a_callback`) — donc leur chemin d'exécution est strictement identique à celui d'avant la 1.38.0.

## Écriture confirmée par l'administrateur

Deux clés facultatives s'ajoutent à l'entrée :

| Clé | Effet |
| --- | --- |
| `risk` | 0 lecture, 1 écriture réversible, 2 sensible, 3 suppression/paiement/droits, 4 exécution de code. Alimente les indications `readOnlyHint` / `destructiveHint` de `tools/list`. |
| `confirm` | `true` : l'appel est mis en file, l'administrateur confirme par e-mail, puis le `callback` s'exécute. |

`risk >= 2` impose `confirm`, et `confirm` impose la portée `editor`.

À la confirmation, le registre est relu : extension désactivée, outil retiré, jeton révoqué,
permission `ext.<nom>` retirée ou `wp_capability` perdue annulent l'exécution. Le `callback` reçoit
alors `[ 'user_id' => …, 'confirmed' => true ]` à la place du résultat du contrôle d'accès, et ses
arguments ont été validés contre `inputSchema` avant la mise en file. Un outil tiers n'entre pas
dans `g2rd_batch`.

**Sans `confirm`**, rien ne change : le `callback` s'exécute immédiatement, même en `editor`. Un
jeton sans permissions enregistrées peut appeler un tel outil ; déclarer `confirm => true` pour
toute écriture que l'administrateur doit voir passer.

## Tests

`tests/phpunit/security/McpAbilitiesFilterTest.php` couvre l'enregistrement nominal, la délégation vers le callback, les quatre garde-fous, les valeurs par défaut restrictives et la non-régression du registre du cœur.

Le registre de filtres de `tests/phpunit/bootstrap.php` (`add_filter` / `apply_filters` / `remove_all_filters`) est une implémentation en mémoire : sans elle, `apply_filters` renvoyait sa valeur inchangée et tout test du point d'extension aurait été vide de sens.
