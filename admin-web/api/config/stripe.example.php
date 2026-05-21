<?php

declare(strict_types=1);

/**
 * Copy to stripe.php and set your Stripe test keys.
 * Do not commit stripe.php once it contains real keys.
 */

return [
    'secret_key'      => 'sk_test_REPLACE_ME',
    'publishable_key' => 'pk_test_REPLACE_ME',
    'currency'        => 'usd',
    'merchant_country'=> 'US',
    'merchant_name'   => 'Aqua Wash',
];
