# Cryptolens PHP

This repository contains functions for interacting with the Cryptolens
Web API from PHP. Currently only activation of keys is supported.

## Code example

```php
<?php
require_once('Cryptolens.php');

$activate = cryptolens_activate(
      // Access token
      'WyI0NjUiLCJBWTBGTlQwZm9WV0FyVnZzMEV1Mm9LOHJmRDZ1SjF0Vk52WTU0VzB2Il0='
      // Product Id
    , 3646
      // License Key
    , 'MPDWY-PQAOW-FKSCH-SGAAU'
      // Machine code
    , '289jf2afs3'
    );

// $activate is now a boolean indicating if the activation attempt was successful or not

?>
```

The code above uses our testing access token, product id, license key and machine code.
In a real values for you can be obtained as follows:

 * Access tokens can be created at https://app.cryptolens.io/User/AccessToken (remember to check 'Activate' and keep everything else unchanged)
 * The product id is found by selecting the relevant product from the list of products
   (https://app.cryptolens.io/Product), and then the product id is found above the list
   of keys.
 * The license key would be obtained from the user in an application dependant way.
 * Currently the PHP library does not compute the machine code, either the machine
   code can be computed by the application, or a dummy value can be used. In a future
   release the library itself will compute the machine code.

## Devolens License Server ML-DSA pilot

With PHP 8.4 or later and OpenSSL 3.5 or later, include `LicenseServerMlDsa.php` and call `cryptolens_verify_local_ml_dsa_license` with the response JSON, pinned public key PEM, product ID and license key.

Request the pilot format from the on-premises License Server with `LicenseFormat=MLDsaV1` on the form POST to `Activate` or `GetKey`. Apply the application's machine, lease and expiry rules to the authenticated claims. Existing RSA requests use the established SDK methods.

## Hosted ML-DSA licenses

Include `LicenseServerMlDsa.php` and call `cryptolens_activate_hosted_ml_dsa_license($token, $publisherKeyPem, $productId, $licenseKey, $machineCode)` or `cryptolens_get_hosted_ml_dsa_license($token, $publisherKeyPem, $productId, $licenseKey)`. Both return verified claims or `false`.

These methods send `LicenseFormat=MLDsaV1` to `https://api.cryptolens.io` and verify the response using your trusted publisher public key before returning claims. Use GetKey to retrieve license state without activating a device. Your application still applies its license policy to the verified claims.

## Choose the signature algorithm in configuration

The configured Activate and GetKey methods return verified claims. RSA is the default and uses PEM. To use ML-DSA-44, supply the trusted public key as a PEM string or a single line of standard Base64 containing its DER SubjectPublicKeyInfo, without the PEM header and footer. The existing ML-DSA verification helpers accept both key encodings.

The example reads the public key from an environment string. Set the token, license key, machine code and product ID for your application. For on-premises licensing, set `serverUrl` to the local License Server address, such as `http://licenses.internal:8080`. Use the publisher key for hosted or relayed signatures and the server response key for locally signed licenses. Apply the application's machine, expiry and lease policy after verification.

```php
require_once 'ConfiguredKey.php';
$client = new CryptolensKeyClient(getenv('DEVOLENS_PUBLIC_KEY'), 'ml-dsa-44');
$token = getenv('DEVOLENS_TOKEN');
$key = getenv('DEVOLENS_LICENSE_KEY');
$claims = $client->activate($token, 1234, $key, $machineCode);
$current = $client->getKey($token, 1234, $key);
```

### Verifying ML-DSA activation files

Call `cryptolens_verify_ml_dsa_activation_file` with the downloaded `.skm` path, the trusted publisher public key in SubjectPublicKeyInfo PEM, the expected product ID, and the expected license key. The file loader accepts files up to 8 MiB and returns the verified license claims.

For a response signed by a local License Server, use `cryptolens_verify_local_ml_dsa_license` with the trusted License Server response public key. If the server forwards a hosted response, verify it with the trusted publisher public key. Apply the application's expiry, machine, and lease rules to the authenticated claims.
