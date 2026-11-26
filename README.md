# CerfaHub PHP SDK

Le client PHP de l'[API CerfaHub](https://cerfahub.fr/api) : envoyez les données d'un formulaire CERFA en JSON, recevez
le PDF officiel rempli.

Le client demande le jeton OAuth2, le garde et le renouvelle, et transforme chaque erreur de l'API en exception.

## Installation

```bash
composer require silarhi/cerfahub-php
```

PHP 8.2 ou plus. Le SDK passe par le client HTTP PSR-18 de votre projet (Symfony HttpClient, Guzzle...), trouvé tout
seul : si votre projet n'en a pas, ajoutez-en un, par exemple `composer require symfony/http-client nyholm/psr7`.

## Votre premier PDF

Créez une clé API depuis votre tableau de bord CerfaHub, puis :

```php
use Silarhi\CerfaHub\Client;

$cerfahub = new Client('VOTRE_CLIENT_ID', 'VOTRE_CLIENT_SECRET');

$pdf = $cerfahub->generate('15776', '02', [
    'vehicule' => ['immatriculation' => 'FG-482-KL'],
    'vendeur' => ['nom' => 'MARTIN Jean-Pierre'],
    'acheteur' => ['nom' => 'DUBOIS Claire'],
    'signatureVendeur' => ['lieu' => 'Toulouse', 'date' => '2026-10-28'],
]);

$pdf->save('cession.pdf');
```

Les champs de chaque formulaire, leur type et leurs contraintes sont dans son schéma (`schema()`) et dans l'onglet API
de sa page sur [cerfahub.fr](https://cerfahub.fr/cerfa).

Une clé `test_` (environnement Test) marche sans rien changer : ses PDF portent la mention SPÉCIMEN et ne comptent pas
dans votre plan.

## Le jeton dans une application web

Le jeton vaut une heure. Le client le garde en mémoire, ce qui suffit pour un script ou un worker. Dans une application
web, chaque requête PHP repart de zéro : sans cache, chacune redemanderait un jeton et finirait bloquée par la limite
de débit de `/oauth/token`. Donnez au client un cache PSR-16, celui de votre framework :

```php
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Cache\Psr16Cache;

$cerfahub = new Client('VOTRE_CLIENT_ID', 'VOTRE_CLIENT_SECRET', cache: new Psr16Cache(new FilesystemAdapter()));
```

Avec Laravel, `Cache::store()` est déjà un cache PSR-16. Le jeton y est rangé sous une clé propre à la clé API et à
l'URL de l'API.

## Les méthodes

| Méthode                                                 | Rend                                              |
| ------------------------------------------------------- | ------------------------------------------------- |
| `cerfas()`                                              | la liste des CERFA disponibles                    |
| `cerfa($numero, $version = 'latest')`                   | un CERFA                                          |
| `versions($numero)`                                     | ses versions (millésimes)                         |
| `schema($numero, $version = 'latest')`                  | son schéma JSON, sous la clé `schema`             |
| `validate($numero, $version, $data)`                    | `['valid' => true, 'cerfa' => ..., 'version' => ...]`, sans PDF ni facturation |
| `generate($numero, $version, $data, storeDocument: true)` | un `GeneratedPdf`                               |

`$version` vaut `latest` ou un numéro à deux chiffres (`02`). `latest` suit la version la plus récente : en
production, fixez-la, et passez à la suivante quand vous l'avez testée.

`GeneratedPdf` a `content` (les octets du PDF), `save($chemin)`, `documentId` (quand l'environnement garde ses documents
dans Mes documents), `requestId` (à donner au support), et `deprecation` / `sunset` quand une version plus récente
existe ou que celle-ci sera retirée. `storeDocument: false` ne garde pas ce document dans Mes documents.

## Les erreurs

Toutes les exceptions implémentent `Silarhi\CerfaHub\Exception\CerfaHubException`. Celles de l'API étendent
`ApiException`, qui porte `getStatus()`, `getTitle()`, `getDetail()`, `getRequestId()` et `getProblem()`.

| Exception                   | Statut  | Quand                                                        |
| --------------------------- | ------- | ------------------------------------------------------------ |
| `ValidationException`       | 422     | les données ne suivent pas le schéma : `violations()`        |
| `PaymentRequiredException`  | 402     | les générations du mois sont épuisées, ou une facture attend |
| `RateLimitException`        | 429     | trop d'appels : `getRetryAfter()` secondes à attendre        |
| `AuthenticationException`   | 401, 403 | clé refusée, ou scope manquant                              |
| `NotFoundException`         | 404     | CERFA ou version introuvable                                 |
| `NotAvailableException`     | 409     | version pas encore disponible à la génération                |
| `GoneException`             | 410     | version retirée                                              |
| `ApiException`              | autre   | 400, 406, 413, 5xx                                           |
| `TransportException`        |         | l'API n'a pas pu être jointe                                 |
| `UnexpectedResponseException` |       | une réponse qui n'est pas celle de l'API (proxy, mauvaise URL) |

Une erreur 422 donne chaque champ en cause, pour l'afficher sous le bon champ de votre formulaire :

```php
use Silarhi\CerfaHub\Exception\ValidationException;

try {
    $pdf = $cerfahub->generate('15776', '02', $data);
} catch (ValidationException $exception) {
    foreach ($exception->violations() as $violation) {
        // $violation->propertyPath : "/vendeur/nom" (JSON Pointer), $violation->message, $violation->code
    }
}
```

Le client ne réessaie pas tout seul après une 429 : à vous de décider d'attendre ou de mettre l'appel en file.

## Licence

MIT, voir [LICENSE](LICENSE).
