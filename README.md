# CerfaHub PHP SDK

The PHP client of the [CerfaHub API](https://cerfahub.fr/api): send the data of a French CERFA form as JSON, get back
the official PDF, filled in.

The client requests the OAuth2 token, keeps and renews it, and turns each API error into an exception.

## Installation

```bash
composer require silarhi/cerfahub-php
```

PHP 8.2 or later. The SDK uses your project's PSR-18 HTTP client (Symfony HttpClient, Guzzle...), discovered
automatically: if your project has none, add one, for example `composer require symfony/http-client nyholm/psr7`.

## Your first PDF

Create an API key from your CerfaHub dashboard, then:

```php
use Silarhi\CerfaHub\Client;

$cerfahub = new Client('YOUR_CLIENT_ID', 'YOUR_CLIENT_SECRET');

$pdf = $cerfahub->generate('15776', '02', [
    'vehicule' => ['immatriculation' => 'FG-482-KL'],
    'vendeur' => ['nom' => 'MARTIN Jean-Pierre'],
    'acheteur' => ['nom' => 'DUBOIS Claire'],
    'signatureVendeur' => ['lieu' => 'Toulouse', 'date' => '2026-10-28'],
]);

$pdf->save('cession.pdf');
```

The fields of each form, their types and their constraints are in its schema (`schema()`) and in the API tab of its
page on [cerfahub.fr](https://cerfahub.fr/cerfa). Field names are in French, as on the forms themselves.

A `test_` key (Test environment) works without any other change: its PDFs are stamped SPÉCIMEN and do not count
towards your plan.

## The token in a web application

A token is valid for one hour. The client keeps it in memory, which is enough for a script or a worker. In a web
application, each PHP request starts from scratch: without a cache, each one would request a new token and end up
blocked by the rate limit of `/oauth/token`. Give the client a PSR-16 cache, your framework's:

```php
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Cache\Psr16Cache;

$cerfahub = new Client('YOUR_CLIENT_ID', 'YOUR_CLIENT_SECRET', cache: new Psr16Cache(new FilesystemAdapter()));
```

With Laravel, `Cache::store()` already is a PSR-16 cache. The token is stored under a key specific to the API key and
the API URL.

## Methods

| Method                                                    | Returns                                                                            |
| --------------------------------------------------------- | ---------------------------------------------------------------------------------- |
| `cerfas()`                                                | the list of available CERFA forms                                                  |
| `cerfa($numero, $version = 'latest')`                     | a CERFA form                                                                       |
| `versions($numero)`                                       | its versions (millésimes)                                                          |
| `schema($numero, $version = 'latest')`                    | its JSON schema, under the `schema` key                                            |
| `validate($numero, $version, $data)`                      | `['valid' => true, 'cerfa' => ..., 'version' => ...]`, with no PDF and no billing |
| `generate($numero, $version, $data, storeDocument: true)` | a `GeneratedPdf`                                                                   |

`$version` is `latest` or a two-digit number (`02`). `latest` follows the newest version: in production, pin it, and
move to the next one once you have tested it.

`GeneratedPdf` has `content` (the bytes of the PDF), `save($path)`, `documentId` (when the environment keeps its
documents in Mes documents), `requestId` (to give to support), and `deprecation` / `sunset` when a newer version
exists or this one is going to be retired. `storeDocument: false` does not keep this document in Mes documents.

## Errors

Every exception implements `Silarhi\CerfaHub\Exception\CerfaHubException`. Those of the API extend `ApiException`,
which carries `getStatus()`, `getTitle()`, `getDetail()`, `getRequestId()` and `getProblem()`.

| Exception                     | Status   | When                                                           |
| ----------------------------- | -------- | -------------------------------------------------------------- |
| `ValidationException`         | 422      | the data does not match the schema: `violations()`             |
| `PaymentRequiredException`    | 402      | the generations of the month are used up, or an invoice is due |
| `RateLimitException`          | 429      | too many calls: wait `getRetryAfter()` seconds                 |
| `AuthenticationException`     | 401, 403 | key refused, or missing scope                                  |
| `NotFoundException`           | 404      | unknown CERFA or version                                       |
| `NotAvailableException`       | 409      | version not available for generation yet                       |
| `GoneException`               | 410      | retired version                                                |
| `ApiException`                | other    | 400, 406, 413, 5xx                                             |
| `TransportException`          |          | the API could not be reached                                   |
| `UnexpectedResponseException` |          | an answer that is not the API's (proxy, wrong URL)             |

A 422 error gives each faulty field, so that you can show it under the right field of your form:

```php
use Silarhi\CerfaHub\Exception\ValidationException;

try {
    $pdf = $cerfahub->generate('15776', '02', $data);
} catch (ValidationException $exception) {
    foreach ($exception->violations() as $violation) {
        // $violation->propertyPath: "/vendeur/nom" (JSON Pointer), $violation->message, $violation->code
    }
}
```

The client does not retry on its own after a 429: it is up to you to wait or to queue the call.

## License

MIT, see [LICENSE](LICENSE).
