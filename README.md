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
