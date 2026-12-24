<?php

declare(strict_types=1);

namespace Tests\Unit\Handlers\Reply;

use Buckaroo\Config\DefaultConfig;
use Buckaroo\Handlers\Reply\HttpPost;
use Tests\Support\TestHelpers;
use Tests\TestCase;

class HttpPostTest extends TestCase
{
    private const WEBSITE_KEY = 'testwebsite';

    /** Dummy secret for the hand-rolled signature-security vectors below; not a real key. */
    private const SECRET = 'test-only-secret';

    public function test_validates_correct_brq_signature(): void
    {
        $config = new DefaultConfig($_ENV['BPE_WEBSITE_KEY'], $_ENV['BPE_SECRET_KEY']);
        $data = [
            'brq_amount' => '10.00',
            'brq_currency' => 'EUR',
            'brq_invoicenumber' => 'INV-001',
            'brq_websitekey' => $_ENV['BPE_WEBSITE_KEY'],
        ];

        // Generate valid signature
        $signature = TestHelpers::generateHttpPostSignature($data);
        $data['brq_signature'] = $signature;

        $handler = new HttpPost($config, $data);
        $isValid = $handler->validate();

        $this->assertTrue($isValid, 'Valid brq_ signature should be accepted');
    }

    public function test_includes_add_and_cust_prefixes(): void
    {
        $config = new DefaultConfig($_ENV['BPE_WEBSITE_KEY'], $_ENV['BPE_SECRET_KEY']);
        $data = [
            'brq_amount' => '15.00',
            'add_custom_field' => 'custom_value',
            'cust_customer_id' => '12345',
            'brq_websitekey' => $_ENV['BPE_WEBSITE_KEY'],
        ];

        // Generate signature that includes add_ and cust_ prefixes
        $signature = TestHelpers::generateHttpPostSignature($data);
        $data['brq_signature'] = $signature;

        $handler = new HttpPost($config, $data);
        $isValid = $handler->validate();

        $this->assertTrue($isValid, 'Signature should include add_ and cust_ prefixed fields');
    }

    public function test_decodes_all_html_entity_types(): void
    {
        $config = new DefaultConfig($_ENV['BPE_WEBSITE_KEY'], $_ENV['BPE_SECRET_KEY']);

        // Test named HTML entities
        $namedData = [
            'brq_description' => 'Test &amp; Payment',
            'brq_amount' => '10.00',
            'brq_websitekey' => $_ENV['BPE_WEBSITE_KEY'],
        ];
        $namedSignature = TestHelpers::generateHttpPostSignature($namedData);
        $namedData['brq_signature'] = $namedSignature;
        $namedHandler = new HttpPost($config, $namedData);
        $this->assertTrue($namedHandler->validate(), 'Named HTML entities should be decoded');

        // Test numeric HTML entities
        $numericData = [
            'brq_description' => 'Less than: &#60; Greater than: &#62;',
            'brq_amount' => '10.00',
            'brq_websitekey' => $_ENV['BPE_WEBSITE_KEY'],
        ];
        $numericSignature = TestHelpers::generateHttpPostSignature($numericData);
        $numericData['brq_signature'] = $numericSignature;
        $numericHandler = new HttpPost($config, $numericData);
        $this->assertTrue($numericHandler->validate(), 'Numeric HTML entities should be decoded');

        // Test hexadecimal HTML entities
        $hexData = [
            'brq_description' => 'Less than: &#x3C; Greater than: &#x3E; Ampersand: &#x26;',
            'brq_amount' => '10.00',
            'brq_websitekey' => $_ENV['BPE_WEBSITE_KEY'],
        ];
        $hexSignature = TestHelpers::generateHttpPostSignature($hexData);
        $hexData['brq_signature'] = $hexSignature;
        $hexHandler = new HttpPost($config, $hexData);
        $this->assertTrue($hexHandler->validate(), 'Hexadecimal HTML entities should be decoded');

        // Test mixed HTML entity types
        $mixedData = [
            'brq_description' => '&lt; &gt; &amp; &quot; &#60; &#x3C;',
            'brq_amount' => '10.00',
            'brq_websitekey' => $_ENV['BPE_WEBSITE_KEY'],
        ];
        $mixedSignature = TestHelpers::generateHttpPostSignature($mixedData);
        $mixedData['brq_signature'] = $mixedSignature;
        $mixedHandler = new HttpPost($config, $mixedData);
        $this->assertTrue($mixedHandler->validate(), 'Mixed HTML entity types should all be decoded');
    }

    public function test_uses_case_insensitive_sorting(): void
    {
        $config = new DefaultConfig($_ENV['BPE_WEBSITE_KEY'], $_ENV['BPE_SECRET_KEY']);

        // Data with mixed case keys - sorting should be case-insensitive
        $data = [
            'brq_Zebra' => 'last',
            'brq_apple' => 'first',
            'brq_Banana' => 'second',
            'brq_websitekey' => $_ENV['BPE_WEBSITE_KEY'],
        ];

        // Generate signature
        $signature = TestHelpers::generateHttpPostSignature($data);
        $data['brq_signature'] = $signature;

        $handler = new HttpPost($config, $data);
        $isValid = $handler->validate();

        $this->assertTrue($isValid, 'Keys should be sorted case-insensitively');
    }

    public function test_rejects_invalid_signature(): void
    {
        $config = new DefaultConfig($_ENV['BPE_WEBSITE_KEY'], $_ENV['BPE_SECRET_KEY']);
        $data = [
            'brq_amount' => '10.00',
            'brq_currency' => 'EUR',
            'brq_signature' => 'invalid_signature_that_wont_match',
            'brq_websitekey' => $_ENV['BPE_WEBSITE_KEY'],
        ];

        $handler = new HttpPost($config, $data);
        $isValid = $handler->validate();

        $this->assertFalse($isValid, 'Invalid signature should be rejected');
    }

    public function test_handles_mixed_case_prefixes(): void
    {
        $config = new DefaultConfig($_ENV['BPE_WEBSITE_KEY'], $_ENV['BPE_SECRET_KEY']);

        // Mix of lowercase and uppercase prefixes
        $data = [
            'brq_amount' => '30.00',
            'BRQ_CURRENCY' => 'EUR',
            'add_field' => 'value1',
            'ADD_FIELD2' => 'value2',
            'cust_id' => '123',
            'CUST_NAME' => 'John',
            'brq_websitekey' => $_ENV['BPE_WEBSITE_KEY'],
        ];

        // Generate signature
        $signature = TestHelpers::generateHttpPostSignature($data);
        $data['brq_signature'] = $signature;

        $handler = new HttpPost($config, $data);
        $isValid = $handler->validate();

        $this->assertTrue($isValid, 'Mixed case prefixes should all be included');
    }

    public function test_ignores_unknown_prefixes(): void
    {
        $config = new DefaultConfig($_ENV['BPE_WEBSITE_KEY'], $_ENV['BPE_SECRET_KEY']);

        // Data with unknown prefix
        $data = [
            'brq_amount' => '10.00',
            'unknown_field' => 'should_be_ignored',
            'random_data' => 'also_ignored',
            'brq_websitekey' => $_ENV['BPE_WEBSITE_KEY'],
        ];

        // Generate signature - should only include brq_ prefixed fields
        $signature = TestHelpers::generateHttpPostSignature($data);
        $data['brq_signature'] = $signature;

        $handler = new HttpPost($config, $data);
        $isValid = $handler->validate();

        $this->assertTrue($isValid, 'Unknown prefixes should be ignored in signature calculation');
    }

    public function test_handles_uppercase_signature_field(): void
    {
        $config = new DefaultConfig($_ENV['BPE_WEBSITE_KEY'], $_ENV['BPE_SECRET_KEY']);
        $data = [
            'BRQ_AMOUNT' => '50.00',
            'BRQ_CURRENCY' => 'USD',
            'BRQ_WEBSITEKEY' => $_ENV['BPE_WEBSITE_KEY'],
        ];

        // Generate signature and add as uppercase
        $signature = TestHelpers::generateHttpPostSignature($data);
        $data['BRQ_SIGNATURE'] = $signature;

        $handler = new HttpPost($config, $data);
        $isValid = $handler->validate();

        $this->assertTrue($isValid, 'Uppercase BRQ_SIGNATURE should be recognized');
    }

    public function test_rejects_tampered_data(): void
    {
        $config = new DefaultConfig($_ENV['BPE_WEBSITE_KEY'], $_ENV['BPE_SECRET_KEY']);

        // Original data
        $originalData = [
            'brq_amount' => '10.00',
            'brq_currency' => 'EUR',
            'brq_websitekey' => $_ENV['BPE_WEBSITE_KEY'],
        ];

        // Generate signature with original data
        $signature = TestHelpers::generateHttpPostSignature($originalData);

        // Tamper with the data (change amount)
        $tamperedData = [
            'brq_amount' => '1000.00', // Changed!
            'brq_currency' => 'EUR',
            'brq_signature' => $signature,
            'brq_websitekey' => $_ENV['BPE_WEBSITE_KEY'],
        ];

        $handler = new HttpPost($config, $tamperedData);
        $isValid = $handler->validate();

        $this->assertFalse($isValid, 'Tampered data should fail validation');
    }

    public function test_rejects_signature_with_wrong_secret_key(): void
    {
        // Generate signature with one secret key
        $data = [
            'brq_amount' => '10.00',
            'brq_currency' => 'EUR',
            'brq_websitekey' => $_ENV['BPE_WEBSITE_KEY'],
        ];

        $signature = TestHelpers::generateHttpPostSignature($data, 'correct_secret_key');
        $data['brq_signature'] = $signature;

        // Validate with different secret key
        $config = new DefaultConfig($_ENV['BPE_WEBSITE_KEY'], 'wrong_secret_key');
        $handler = new HttpPost($config, $data);
        $isValid = $handler->validate();

        $this->assertFalse($isValid, 'Signature generated with different secret key should be rejected');
    }

    public function test_handles_numeric_values(): void
    {
        $config = new DefaultConfig($_ENV['BPE_WEBSITE_KEY'], $_ENV['BPE_SECRET_KEY']);

        // Values that might be numeric
        $data = [
            'brq_amount' => '99.99',
            'brq_statuscode' => '190',
            'brq_quantity' => '5',
            'brq_websitekey' => $_ENV['BPE_WEBSITE_KEY'],
        ];

        $signature = TestHelpers::generateHttpPostSignature($data);
        $data['brq_signature'] = $signature;

        $handler = new HttpPost($config, $data);
        $isValid = $handler->validate();

        $this->assertTrue($isValid, 'Numeric string values should be handled correctly');
    }

    public function test_handles_special_characters_in_values(): void
    {
        $config = new DefaultConfig($_ENV['BPE_WEBSITE_KEY'], $_ENV['BPE_SECRET_KEY']);

        $data = [
            'brq_description' => 'Order #123 - Special chars: <>"\'/\\',
            'brq_amount' => '10.00',
            'brq_websitekey' => $_ENV['BPE_WEBSITE_KEY'],
        ];

        $signature = TestHelpers::generateHttpPostSignature($data);
        $data['brq_signature'] = $signature;

        $handler = new HttpPost($config, $data);
        $isValid = $handler->validate();

        $this->assertTrue($isValid, 'Special characters in values should be handled correctly');
    }

    public function test_rejects_invalid_or_missing_signatures(): void
    {
        $config = new DefaultConfig($_ENV['BPE_WEBSITE_KEY'], $_ENV['BPE_SECRET_KEY']);

        // Test missing signature field
        $missingData = [
            'brq_amount' => '10.00',
            'brq_currency' => 'EUR',
            'brq_invoicenumber' => 'INV-001',
            'brq_websitekey' => $_ENV['BPE_WEBSITE_KEY'],
        ];
        $missingHandler = new HttpPost($config, $missingData);
        $this->assertFalse($missingHandler->validate(), 'Missing signature field should fail validation');

        // Test empty signature
        $emptyData = [
            'brq_amount' => '10.00',
            'brq_currency' => 'EUR',
            'brq_signature' => '',
            'brq_websitekey' => $_ENV['BPE_WEBSITE_KEY'],
        ];
        $emptyHandler = new HttpPost($config, $emptyData);
        $this->assertFalse($emptyHandler->validate(), 'Empty signature should fail validation');

        // Test whitespace-only signature
        $whitespaceData = [
            'brq_amount' => '10.00',
            'brq_currency' => 'EUR',
            'brq_signature' => '   ',
            'brq_websitekey' => $_ENV['BPE_WEBSITE_KEY'],
        ];
        $whitespaceHandler = new HttpPost($config, $whitespaceData);
        $this->assertFalse($whitespaceHandler->validate(), 'Whitespace-only signature should fail validation');
    }

    public function test_handles_payload_with_only_the_website_key(): void
    {
        $config = new DefaultConfig($_ENV['BPE_WEBSITE_KEY'], $_ENV['BPE_SECRET_KEY']);

        // Only the website key, the signature and unknown fields
        $data = [
            'unknown_field' => 'value',
            'random_data' => 'test',
            'brq_websitekey' => $_ENV['BPE_WEBSITE_KEY'],
        ];

        $signature = sha1('brq_websitekey=' . $_ENV['BPE_WEBSITE_KEY'] . $_ENV['BPE_SECRET_KEY']);
        $data['brq_signature'] = $signature;

        $handler = new HttpPost($config, $data);
        $isValid = $handler->validate();

        $this->assertTrue($isValid, 'Unknown fields should not be needed for a valid signature');
    }

    public function test_handles_unicode_and_multibyte_characters(): void
    {
        $config = new DefaultConfig($_ENV['BPE_WEBSITE_KEY'], $_ENV['BPE_SECRET_KEY']);

        // Test common Unicode characters (accents, symbols)
        $unicodeData = [
            'brq_description' => 'Café ☕ Payment',
            'brq_customer' => 'José García',
            'brq_amount' => '10.00',
            'brq_websitekey' => $_ENV['BPE_WEBSITE_KEY'],
        ];
        $unicodeSignature = TestHelpers::generateHttpPostSignature($unicodeData);
        $unicodeData['brq_signature'] = $unicodeSignature;
        $unicodeHandler = new HttpPost($config, $unicodeData);
        $this->assertTrue($unicodeHandler->validate(), 'Unicode characters should be handled correctly');

        // Test multibyte characters (CJK, Arabic)
        $multibyteData = [
            'brq_description' => '日本語 中文 العربية',
            'brq_amount' => '25.00',
            'brq_websitekey' => $_ENV['BPE_WEBSITE_KEY'],
        ];
        $multibyteSignature = TestHelpers::generateHttpPostSignature($multibyteData);
        $multibyteData['brq_signature'] = $multibyteSignature;
        $multibyteHandler = new HttpPost($config, $multibyteData);
        $this->assertTrue($multibyteHandler->validate(), 'Multibyte characters should be handled correctly');
    }

    public function test_includes_fields_with_empty_values(): void
    {
        $config = new DefaultConfig($_ENV['BPE_WEBSITE_KEY'], $_ENV['BPE_SECRET_KEY']);

        $data = [
            'brq_amount' => '10.00',
            'brq_description' => '',
            'brq_currency' => 'EUR',
            'brq_websitekey' => $_ENV['BPE_WEBSITE_KEY'],
        ];

        $signature = TestHelpers::generateHttpPostSignature($data);
        $data['brq_signature'] = $signature;

        $handler = new HttpPost($config, $data);
        $isValid = $handler->validate();

        $this->assertTrue($isValid, 'Fields with empty values should be included in signature');
    }

    public function test_handles_field_names_with_multiple_underscores(): void
    {
        $config = new DefaultConfig($_ENV['BPE_WEBSITE_KEY'], $_ENV['BPE_SECRET_KEY']);

        $data = [
            'brq_service_some_long_field_name' => 'value',
            'brq_amount' => '10.00',
            'brq_websitekey' => $_ENV['BPE_WEBSITE_KEY'],
        ];

        $signature = TestHelpers::generateHttpPostSignature($data);
        $data['brq_signature'] = $signature;

        $handler = new HttpPost($config, $data);
        $isValid = $handler->validate();

        $this->assertTrue($isValid, 'Field names with multiple underscores should be handled');
    }

    /**
     * Regression vectors modelled on real Buckaroo push traffic (synthetic values).
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public function gatewayPushShapeProvider(): array
    {
        $paypal = 'ADD_initiated_by_magento=1&ADD_service_action_from_magento=pay'
            . '&brq_amount=26.62&brq_currency=EUR&brq_customer_name=Test+Person&brq_description=Order+100000001'
            . '&brq_invoicenumber=100000001&brq_mutationtype=Processing&brq_ordernumber=100000001'
            . '&brq_payment=00000000000000000000000000000001'
            . '&brq_SERVICE_paypal_address_line_1=Example+Street+1&brq_SERVICE_paypal_admin_area_2=Example+City'
            . '&brq_SERVICE_paypal_CustomerName=Test+Person&brq_SERVICE_paypal_orderId=EXAMPLEPPORDER1'
            . '&brq_SERVICE_paypal_payerCountry=NL&brq_SERVICE_paypal_payerEmail=payer%40example.com'
            . '&brq_SERVICE_paypal_payerFirstname=Test&brq_SERVICE_paypal_payerLastname=Person'
            . '&brq_SERVICE_paypal_paypalCaptureId=EXAMPLECAPTURE1&brq_SERVICE_paypal_paypalTransactionID=EXAMPLEPPORDER1'
            . '&brq_SERVICE_paypal_postal_code=1234AB&brq_SERVICE_paypal_ProtectionEligibility=Eligible'
            . '&brq_SERVICE_paypal_ProtectionEligibilityType=ItemNotReceivedEligible%2cUnauthorizedPaymentEligible'
            . '&brq_SERVICE_paypal_VersionAsProperty=2&brq_statuscode=190&brq_statuscode_detail=S990'
            . '&brq_statusmessage=The+request+was+successful.&brq_test=true&brq_timestamp=2026-01-01+00%3a00%3a00'
            . '&brq_transaction_method=paypal&brq_transaction_type=V010'
            . '&brq_transactions=00000000000000000000000000000002&brq_websitekey=EXAMPLEKEY01';

        $ideal = 'ADD_initiated_by_magento=1&ADD_service_action_from_magento=payremainder'
            . '&brq_amount=11.62&brq_currency=EUR&brq_customer_name=T%c3%a8st+Person&brq_description=Order+100000002'
            . '&brq_invoicenumber=100000002&brq_mutationtype=Collecting&brq_ordernumber=100000002'
            . '&brq_payer_hash=00000000000000000000000000000000000000000000000000000000000000000000000000000000000000000000000000000000000000000000000000000000'
            . '&brq_payment=00000000000000000000000000000003'
            . '&brq_relatedtransaction_partialpayment=00000000000000000000000000000004'
            . '&brq_SERVICE_ideal_consumerBIC=BANKNL2A&brq_SERVICE_ideal_consumerIBAN=NL00BANK0123456789'
            . '&brq_SERVICE_ideal_consumerIssuer=Test+Bank&brq_SERVICE_ideal_consumerName=T%c3%a8st+Person'
            . '&brq_SERVICE_ideal_transactionId=0000000000000001&brq_statuscode=190&brq_statuscode_detail=S990'
            . '&brq_statusmessage=The+request+was+successful.&brq_test=true&brq_timestamp=2026-01-01+00%3a00%3a00'
            . '&brq_transaction_method=ideal&brq_transaction_type=C021'
            . '&brq_transactions=00000000000000000000000000000005&brq_websitekey=EXAMPLEKEY01'
            . '&CUST_CustomerBillingCity=Example+City&CUST_CustomerBillingCountry=Netherlands'
            . '&CUST_CustomerBillingEmail=payer%40example.com&CUST_CustomerBillingFirstName=Test'
            . '&CUST_CustomerBillingHouseNumber=41&CUST_CustomerBillingLastName=Person'
            . '&CUST_CustomerBillingPostcode=1234+AB&CUST_CustomerBillingStreet=Example+Street'
            . '&CUST_CustomerBillingTelephone=0600000000&CUST_CustomerShippingCity=Example+City'
            . '&CUST_CustomerShippingCountry=Netherlands&CUST_CustomerShippingEmail=payer%40example.com'
            . '&CUST_CustomerShippingFirstName=Test&CUST_CustomerShippingHouseNumber=41'
            . '&CUST_CustomerShippingLastName=Person&CUST_CustomerShippingPostcode=1234+AB'
            . '&CUST_CustomerShippingStreet=Example+Street&CUST_CustomerShippingTelephone=0600000000';

        return [
            'PayPal (native snake_case service fields, ADD_ prefix)' => [$paypal, '576c06ad5797eeb2e212b07f759c05a13df5424a'],
            'iDEAL pay-remainder (full CUST_ block, UTF-8)' => [$ideal, '2a69597bdfaf67e0ba6cec1c7fc8ec84b4d0656b'],
        ];
    }

    /**
     * @dataProvider gatewayPushShapeProvider
     */
    public function test_validates_gateway_push_shape(string $body, string $signature): void
    {
        $config = new DefaultConfig('EXAMPLEKEY01', 'golden-secret-not-a-real-key');
        $data = $this->parseFormBody($body);
        $data['brq_signature'] = $signature;

        $handler = new HttpPost($config, $data);

        $this->assertTrue($handler->validate(), 'A push in this gateway shape must validate against the pinned signature');
    }

    /**
     * @dataProvider gatewayPushShapeProvider
     */
    public function test_tampering_a_gateway_push_shape_fails(string $body, string $signature): void
    {
        $config = new DefaultConfig('EXAMPLEKEY01', 'golden-secret-not-a-real-key');
        $data = $this->parseFormBody($body);
        $data['brq_amount'] = '9999.00'; // tamper
        $data['brq_signature'] = $signature;

        $handler = new HttpPost($config, $data);

        $this->assertFalse($handler->validate(), 'Tampering any signed field must break validation');
    }

    /**
     * Parse an application/x-www-form-urlencoded body the way the platform delivers it to
     * the SDK: values url-decoded, original key names preserved.
     *
     * @return array<string, string>
     */
    private function parseFormBody(string $body): array
    {
        $data = [];
        foreach (explode('&', $body) as $pair) {
            [$key, $value] = array_pad(explode('=', $pair, 2), 2, '');
            $data[urldecode($key)] = urldecode($value);
        }

        return $data;
    }

    /* ---------------------------------------------------------------------
     * Signature-security invariants (mixed-case prefixes / collisions)
     * ------------------------------------------------------------------ */

    public function test_all_prefix_case_variants_are_signed_with_original_names(): void
    {
        foreach (['brq', 'add', 'cust'] as $prefix) {
            for ($mask = 0; $mask < (1 << strlen($prefix)); $mask++) {
                $variant = $prefix;
                for ($index = 0; $index < strlen($prefix); $index++) {
                    if ($mask & (1 << $index)) {
                        $variant[$index] = strtoupper($variant[$index]);
                    }
                }
                $key = $variant . '_reference';
                $payload = $this->sign([$key => 'original']);
                $this->assertTrue($this->validateSecurityPayload($payload), $key);
                $payload[$key] = 'changed';
                $this->assertFalse($this->validateSecurityPayload($payload), $key);
            }
        }
    }

    public function test_collisions_fail_even_when_both_values_are_signed(): void
    {
        foreach (['brq', 'add', 'cust'] as $prefix) {
            foreach ([false, true] as $reverse) {
                $keys = [$prefix . '_reference', ucfirst($prefix) . '_reference'];
                if ($reverse) {
                    $keys = array_reverse($keys);
                }
                $payload = $this->sign([$keys[0] => 'original', $keys[1] => 'override']);
                $this->assertFalse($this->validateSecurityPayload($payload), implode(', ', $keys));
            }
        }
    }

    public function test_duplicate_signatures_and_unknown_key_collisions_are_rejected(): void
    {
        $payload = $this->sign(['brq_statuscode' => '190']);
        foreach ([['BRQ_SIGNATURE' => $payload['brq_signature']], ['other' => 'a', 'OTHER' => 'b']] as $extra) {
            $this->assertFalse($this->validateSecurityPayload($payload + $extra));
            $this->assertFalse($this->validateSecurityPayload(array_reverse($payload + $extra, true)));
        }
    }

    public function test_unsigned_mixed_case_override_is_rejected(): void
    {
        $payload = $this->sign(['brq_statuscode' => '690']) + ['Brq_statuscode' => '190'];
        $this->assertFalse($this->validateSecurityPayload($payload));
        $this->assertFalse($this->validateSecurityPayload(array_reverse($payload, true)));
    }

    public function test_rejects_invalid_signed_field_format(): void
    {
        foreach (['brq_', 'add_', 'add_note_cust_ref'] as $key) {
            $payload = $this->sign([$key => 'v']);
            $this->assertFalse($this->validateSecurityPayload($payload), $key);
        }

        $payload = $this->sign(['add_note' => 'ref add_info=1']);
        $this->assertFalse($this->validateSecurityPayload($payload));
    }

    public function test_rejects_non_string_signed_values(): void
    {
        foreach ([190, 1.5, true, ['190']] as $value) {
            $payload = ['brq_statuscode' => $value] + $this->sign(['brq_statuscode' => '190']);
            $this->assertFalse($this->validateSecurityPayload($payload), var_export($value, true));
        }
    }

    public function test_accepts_empty_values_received_as_null(): void
    {
        $payload = $this->sign(['brq_amount' => '10.00', 'brq_description' => '', 'brq_statuscode' => '190']);
        $payload['brq_description'] = null;
        $handler = new HttpPost(new DefaultConfig(self::WEBSITE_KEY, self::SECRET), $payload);

        $this->assertTrue($handler->validate());
        $this->assertSame('', $handler->signedFields()['brq_description']);

        $payload['brq_statuscode'] = null;
        $this->assertFalse($this->validateSecurityPayload($payload));
    }

    public function test_rejects_reply_when_secret_is_empty(): void
    {
        foreach (['', '   '] as $secret) {
            foreach (['', $secret] as $signedWith) {
                $data = $this->sign(['brq_amount' => '1.00', 'brq_statuscode' => '190'], $signedWith);
                $handler = new HttpPost(new DefaultConfig(self::WEBSITE_KEY, $secret), $data);
                $this->assertFalse($handler->validate(), "'$secret'");
            }
        }
    }

    public function test_accepts_regular_reply_values(): void
    {
        $data = [
            'brq_description' => 'Order 1 a=b, size=L & more',
            'brq_statusmessage' => 'Address: Brq. Street 1, Cust. service',
            'cust_CustomerBillingCompany' => 'Smith & Sons B.V. (ref=42)',
            'add_note' => 'customer added note',
            'brq_SERVICE_ideal_consumerIssuer' => 'ABN AMRO',
        ];
        $data = $this->sign($data);

        $this->assertTrue($this->validateSecurityPayload($data));
    }

    public function test_accepts_the_payment_link_of_a_pay_per_email_reply(): void
    {
        $data = [
            'brq_amount' => '40.05',
            'brq_SERVICE_payperemail_PayLink' =>
                'https://testcheckout.buckaroo.nl/html/?brq_paydirect_trx=DBBE31BD66AF48C2A64B553577D21F9F',
            'brq_statuscode' => '190',
            'brq_transactions' => 'DBBE31BD66AF48C2A64B553577D21F9F,A2E2FCF6D8F44E5C9A1B2C3D4E5F6A7B',
        ];
        $data = $this->sign($data);

        $this->assertTrue($this->validateSecurityPayload($data));
    }

    public function test_rejects_other_values_in_the_payment_link_field(): void
    {
        $values = [
            'https://checkout.buckaroo.nl/html/?brq_paydirect_trx=DBBE31BD66AF48C2A64B553577D21F9Fbrq_statuscode=190',
            'https://checkout.buckaroo.nl/html/?brq_paydirect_trx=DBBE31BD66AF48C2A64B553577D21F9F&brq_x=1',
            'https://checkout.buckaroo.nl/html/?brq_paydirect_trx=123',
            'text https://checkout.buckaroo.nl/html/?brq_paydirect_trx=DBBE31BD66AF48C2A64B553577D21F9F',
            'https://checkout.buckaroo.nl/brq_x=1/?brq_paydirect_trx=DBBE31BD66AF48C2A64B553577D21F9F',
            "https://checkout.buckaroo.nl/html/?brq_paydirect_trx=DBBE31BD66AF48C2A64B553577D21F9F\n",
            'https://checkout.buckaroo.nl/html/?brq_paydirect_trx=DBBE31BD66AF48C2A64B553577D21F9F&#10;',
        ];
        foreach ($values as $value) {
            $data = ['brq_SERVICE_payperemail_PayLink' => $value];
            $data = $this->sign($data);
            $this->assertFalse($this->validateSecurityPayload($data), $value);
        }
    }

    public function test_rejects_a_payment_link_value_in_another_field(): void
    {
        $value = 'https://checkout.buckaroo.nl/html/?brq_paydirect_trx=DBBE31BD66AF48C2A64B553577D21F9F';
        foreach (['brq_customer_name', 'add_paylink', 'brq_SERVICE_visa_CustomerCardName'] as $key) {
            $data = [$key => $value];
            $data = $this->sign($data);
            $this->assertFalse($this->validateSecurityPayload($data), $key);
        }
    }

    public function test_accepts_a_credit_management_invoice_push(): void
    {
        // The fields of a recurring subscription invoice push, as Buckaroo sends them.
        $data = [
            'brq_InvoiceKey' => '22133F1F24D444078D369D8A71F2866E',
            'brq_InvoiceNumber' => '00004499',
            'brq_WebsiteKey' => self::WEBSITE_KEY,
            'brq_DebtorCode' => 'TC12345',
            'brq_DebtorGuid' => '0A1B2C3D4E5F60718293A4B5C6D7E8F9',
            'brq_SchemeKey' => 'abc123',
            'brq_IsTest' => 'False',
            'brq_Type' => 'RegularInvoice',
            'brq_Culture' => 'nl-NL',
            'brq_InvoiceDate' => '2026-12-24T00:00:00.0000000+01:00',
            'brq_DueDate' => '2027-01-07T00:00:00.0000000+01:00',
            'brq_InvoiceStatusCode' => '10',
            'brq_PreviousStepIndex' => '0',
            'brq_PreviousStepDateTime' => '2026-12-24T00:12:34.0000000+01:00',
            'brq_InvoicePayLink' =>
                'https://checkout.buckaroo.nl/html/?brq_paydirect_inv=22133F1F24D444078D369D8A71F2866E',
            'brq_Event' => 'Collecting',
            'brq_EventCategory' => 'Invoice',
            'brq_EventDateTime' => '2026-12-24T00:12:34.0000000+01:00',
            'brq_Currency' => 'EUR',
            'brq_AmountDebit' => '59.99',
            'brq_AmountCredit' => '0.00',
            'brq_AmountAdminCosts' => '0.00',
            'brq_AmountCreditNotes' => '0.00',
            'brq_AmountPaid' => '0.00',
            'brq_AmountAdminCostsPaid' => '0.00',
            'brq_AmountPendingSlow' => '0.00',
            'brq_OpenAmount' => '59.99',
            'brq_OpenAmountAdminCosts' => '0.00',
            'brq_OpenAmountInclAdminCosts' => '59.99',
            'brq_IsPaid' => 'False',
            'brq_DebtorFileGuid' => '',
            'brq_DebtorFilePayLink' => '',
            'brq_DebtorFileNumber' => '',
            'brq_OriginalInvoiceNumber' => '',
            'brq_AmountWriteOffs' => '0.00',
            'brq_IsWrittenOff' => 'False',
            'brq_EventParameters_TransactionKey' => 'DBBE31BD66AF48C2A64B553577D21F9F',
            'brq_EventParameters_TransactionStatusCode' => '791',
            'brq_AdditionalParameters_EndDateSubscriptionTerm' => '2027-01-20',
            'brq_AdditionalParameters_orderId' => '019cb55067ee73a7a0afaedb9cbbc6ae',
            'brq_AdditionalParameters_orderTransactionId' => '019cb55067ee73a7a0afaedb9cbbc6af',
            'brq_AdditionalParameters_StartDateSubscriptionTerm' => '2026-12-24',
            'brq_AdditionalParameters_SubscriptionGuid' => 'F139A881CD674A77AFC8E65FFBCEA19A',
            'brq_AdditionalParameters_sw-context-token' => 'aBcDeF123456',
            'brq_AdditionalParameters_DebtorGuid' => '0A1B2C3D4E5F60718293A4B5C6D7E8F9',
        ];
        $data = $this->signOnly($data);

        $this->assertTrue($this->validateSecurityPayload($data));
    }

    public function test_accepts_a_payment_push_with_a_credit_management_link(): void
    {
        $data = $this->sign([
            'brq_amount' => '22.00',
            'brq_SERVICE_creditmanagement3_InvoiceKey' => 'DBBE31BD66AF48C2A64B553577D21F9F',
            'brq_SERVICE_creditmanagement3_InvoicePayLink' =>
                'https://testcheckout.buckaroo.nl/html/?brq_paydirect_inv=DBBE31BD66AF48C2A64B553577D21F9F',
            'brq_SERVICE_transfer_PaymentReference' => '0000 0000 0000 0000',
            'brq_statuscode' => '190',
        ]);

        $this->assertTrue($this->validateSecurityPayload($data));
    }

    /**
     * @dataProvider paymentLinkFields
     */
    public function test_accepts_only_its_own_link_in_a_payment_link_field(string $name, string $type): void
    {
        $url = 'https://checkout.buckaroo.nl/html/?';
        $links = [
            'transaction' => $url . 'brq_paydirect_trx=DBBE31BD66AF48C2A64B553577D21F9F',
            'invoice' => $url . 'brq_paydirect_inv=DBBE31BD66AF48C2A64B553577D21F9F',
            'debtor file' => $url . 'brq_paydirect_debtor_file=123',
        ];
        foreach ($links as $linkType => $link) {
            $valid = $this->validateSecurityPayload($this->sign([$name => $link]));
            $this->assertSame($linkType === $type, $valid, $linkType);
        }

        $link = $links[$type];
        $values = [
            $link . 'brq_x=1',
            $link . '&brq_x=1',
            $link . "\n",
            'text ' . $link,
            str_replace('/html/', '/brq_x=1/', $link),
        ];
        foreach ($values as $value) {
            $this->assertFalse($this->validateSecurityPayload($this->sign([$name => $value])), $value);
        }

        $others = [
            'brq_customer_name',
            'add_InvoicePayLink',
            'brq_x_InvoicePayLink',
            'add_DebtorFilePayLink',
            'brq_x_DebtorFilePayLink',
        ];
        foreach ($others as $other) {
            $this->assertFalse($this->validateSecurityPayload($this->sign([$other => $link])), $other);
        }
    }

    public static function paymentLinkFields(): array
    {
        return [
            ['brq_SERVICE_payperemail_PayLink', 'transaction'],
            ['brq_InvoicePayLink', 'invoice'],
            ['brq_SERVICE_creditmanagement3_InvoicePayLink', 'invoice'],
            ['brq_DebtorFilePayLink', 'debtor file'],
            ['brq_SERVICE_creditmanagement3_DebtorFilePayLink', 'debtor file'],
        ];
    }

    public function test_rejects_other_values_in_the_invoice_payment_link_field(): void
    {
        $values = [
            'https://checkout.buckaroo.nl/html/?brq_paydirect_inv=22133F1F24D444078D369D8A71F2866Ebrq_statuscode=190',
            'https://checkout.buckaroo.nl/html/?brq_paydirect_inv=22133F1F24D444078D369D8A71F2866E&brq_x=1',
            'https://checkout.buckaroo.nl/html/?brq_paydirect_inv=123',
            'https://checkout.buckaroo.nl/html/?brq_paydirect_trx=22133F1F24D444078D369D8A71F2866E',
            'text https://checkout.buckaroo.nl/html/?brq_paydirect_inv=22133F1F24D444078D369D8A71F2866E',
            'https://checkout.buckaroo.nl/brq_x=1/?brq_paydirect_inv=22133F1F24D444078D369D8A71F2866E',
            "https://checkout.buckaroo.nl/html/?brq_paydirect_inv=22133F1F24D444078D369D8A71F2866E\n",
            'https://checkout.buckaroo.nl/html/?brq_paydirect_inv=22133F1F24D444078D369D8A71F2866E&#10;',
        ];
        foreach ($values as $value) {
            $data = ['brq_InvoicePayLink' => $value];
            $data = $this->sign($data);
            $this->assertFalse($this->validateSecurityPayload($data), $value);
        }
    }

    public function test_rejects_an_invoice_payment_link_value_in_another_field(): void
    {
        $value = 'https://checkout.buckaroo.nl/html/?brq_paydirect_inv=22133F1F24D444078D369D8A71F2866E';
        foreach (['brq_customer_name', 'brq_SERVICE_payperemail_PayLink', 'brq_DebtorFilePayLink', 'add_invoicepaylink'] as $key) {
            $data = [$key => $value];
            $data = $this->sign($data);
            $this->assertFalse($this->validateSecurityPayload($data), $key);
        }
    }

    public function test_accepts_regular_parameter_names_and_values(): void
    {
        $data = [
            'ADD_order-id' => '100000123',
            'add_email' => 'cust_service@shop.nl',
            'cust_Reference' => 'quick_add_item',
            'brq_SERVICE_vvvgiftcard_Additional Info' => 'Gift card',
        ];
        $data = $this->sign($data);

        $this->assertTrue($this->validateSecurityPayload($data));
    }

    public function test_signed_fields_returns_decoded_values(): void
    {
        $payload = ['CUST_CustomerBillingCompany' => 'Smith &amp; Sons', 'brq_amount' => '1.00'];
        $payload = $this->sign($payload);

        $handler = new HttpPost(new DefaultConfig(self::WEBSITE_KEY, self::SECRET), $payload);

        $this->assertTrue($handler->validate());
        $this->assertSame('Smith & Sons', $handler->signedFields()['CUST_CustomerBillingCompany']);
    }

    public function test_accepts_a_plain_ampersand_that_is_not_an_entity(): void
    {
        $payload = $this->sign(['brq_description' => 'Smith & Sons; Q&A']);

        $this->assertTrue($this->validateSecurityPayload($payload));
    }

    public function test_accepts_a_reply_signed_for_the_configured_website(): void
    {
        foreach (['brq_websitekey', 'BRQ_WEBSITEKEY', 'Brq_WebsiteKey'] as $key) {
            foreach ([self::WEBSITE_KEY, strtoupper(self::WEBSITE_KEY), ' ' . self::WEBSITE_KEY . ' '] as $value) {
                $payload = $this->signOnly(['brq_amount' => '1.00', $key => $value]);
                $this->assertTrue($this->validateSecurityPayload($payload), "$key '$value'");
            }
        }
    }

    public function test_rejects_a_reply_signed_for_another_website(): void
    {
        foreach (['brq_websitekey', 'BRQ_WEBSITEKEY', 'Brq_WebsiteKey'] as $key) {
            foreach (['otherwebsite', self::WEBSITE_KEY . '2', substr(self::WEBSITE_KEY, 0, -1)] as $value) {
                $payload = $this->signOnly(['brq_amount' => '1.00', $key => $value]);
                $this->assertFalse($this->validateSecurityPayload($payload), "$key '$value'");
            }
        }
    }

    public function test_rejects_a_reply_without_the_configured_website(): void
    {
        foreach ([[], ['brq_websitekey' => ''], ['brq_websitekey' => ' '], ['brq_websitekey' => null]] as $field) {
            $payload = $this->signOnly(['brq_amount' => '1.00'] + $field);
            $this->assertFalse($this->validateSecurityPayload($payload), json_encode($field));
        }
    }

    public function test_rejects_a_website_key_that_was_changed_or_added_after_signing(): void
    {
        $changed = $this->signOnly(['brq_amount' => '1.00', 'brq_websitekey' => 'otherwebsite']);
        $changed['brq_websitekey'] = self::WEBSITE_KEY;
        $this->assertFalse($this->validateSecurityPayload($changed));

        $added = $this->signOnly(['brq_amount' => '1.00']);
        $added['brq_websitekey'] = self::WEBSITE_KEY;
        $this->assertFalse($this->validateSecurityPayload($added));
    }

    public function test_reads_the_website_key_from_the_brq_field(): void
    {
        foreach (['websitekey', 'add_websitekey', 'cust_websitekey'] as $key) {
            $payload = $this->signOnly(['brq_amount' => '1.00', $key => self::WEBSITE_KEY]);
            $this->assertFalse($this->validateSecurityPayload($payload), $key);
        }
    }

    public function test_configured_website_key_ignores_case_and_surrounding_spaces(): void
    {
        $payload = $this->sign(['brq_amount' => '1.00']);
        foreach ([strtoupper(self::WEBSITE_KEY), ' ' . self::WEBSITE_KEY . ' '] as $configured) {
            $handler = new HttpPost(new DefaultConfig($configured, self::SECRET), $payload);
            $this->assertTrue($handler->validate(), "'$configured'");
        }
    }

    public function test_website_key_is_not_compared_when_it_is_not_configured(): void
    {
        foreach (['', ' '] as $configured) {
            $handler = new HttpPost(new DefaultConfig($configured, self::SECRET), $this->sign(['brq_amount' => '1.00']));
            $this->assertTrue($handler->validate(), "'$configured'");
        }
    }

    public function test_signed_fields_returns_validated_fields(): void
    {
        $payload = $this->sign(['brq_amount' => '1.00', 'ADD_note' => 'x']);
        $signed = $payload;
        $payload['statuscode'] = '190';
        $payload['SID'] = 'session';

        $handler = new HttpPost(new DefaultConfig(self::WEBSITE_KEY, self::SECRET), $payload);
        $this->assertSame([], $handler->signedFields(), 'Nothing is signed before validation');

        $this->assertTrue($handler->validate());
        $this->assertSame($signed, $handler->signedFields());
    }

    /**
     * A reply for the configured website, with its signature.
     */
    private function sign(array $fields, string $secret = self::SECRET): array
    {
        return $this->signOnly($fields + ['brq_websitekey' => self::WEBSITE_KEY], $secret);
    }

    /**
     * The given fields with their signature, nothing else added.
     */
    private function signOnly(array $fields, string $secret = self::SECRET): array
    {
        $signed = array_filter($fields, static fn ($key): bool => (bool) preg_match('/^(brq|add|cust)_/i', $key), ARRAY_FILTER_USE_KEY);

        return $fields + ['brq_signature' => sha1($this->serialize($signed) . $secret)];
    }

    /**
     * @param array<string, string|null> $data
     */
    private function serialize(array $data): string
    {
        uksort($data, static fn ($a, $b): int => strcmp(strtolower((string) $a), strtolower((string) $b)));
        $out = '';
        foreach ($data as $key => $value) {
            $out .= $key . '=' . html_entity_decode((string) $value);
        }

        return $out;
    }

    private function validateSecurityPayload(array $payload): bool
    {
        return (new HttpPost(new DefaultConfig(self::WEBSITE_KEY, self::SECRET), $payload))->validate();
    }
}
