<?php

/**
 * Copyright © Mobipaid. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Mobipaid\Mobipaid\Helper;

use Magento\Framework\App\Helper\AbstractHelper;
use Magento\Framework\App\Helper\Context;
use Magento\Framework\App\ProductMetadataInterface;
use Magento\Framework\Locale\TranslatedLists;

/**
 * Mobipaid API calls and shared helpers.
 *
 * Builds API URLs for the live or sandbox environment, creates payment links,
 * sends refunds and formats gateway messages for order comments.
 *
 * @since 1.0.0
 */
class Core extends AbstractHelper
{
    /**
     * Mobipaid API base URL for live payments.
     */
    public const API_LIVE_URL = 'https://live.mobipaid.io/v2';

    /**
     * Mobipaid API base URL for sandbox payments.
     */
    public const API_TEST_URL = 'https://test.mobipaid.io/v2';

    /**
     * ISO 3166-1 alpha-3 to alpha-2 country codes.
     */
    private const COUNTRY_ISO2 = [
        'AFG' => 'AF',
        'ALB' => 'AL',
        'DZA' => 'DZ',
        'ASM' => 'AS',
        'AND' => 'AD',
        'AGO' => 'AO',
        'AIA' => 'AI',
        'ATA' => 'AQ',
        'ATG' => 'AG',
        'ARG' => 'AR',
        'ARM' => 'AM',
        'ABW' => 'AW',
        'AUS' => 'AU',
        'AUT' => 'AT',
        'AZE' => 'AZ',
        'BHS' => 'BS',
        'BHR' => 'BH',
        'BGD' => 'BD',
        'BRB' => 'BB',
        'BLR' => 'BY',
        'BEL' => 'BE',
        'BLZ' => 'BZ',
        'BEN' => 'BJ',
        'BMU' => 'BM',
        'BTN' => 'BT',
        'BOL' => 'BO',
        'BIH' => 'BA',
        'BWA' => 'BW',
        'BVT' => 'BV',
        'BRA' => 'BR',
        'IOT' => 'IO',
        'VGB' => 'VG',
        'BRN' => 'BN',
        'BGR' => 'BG',
        'BFA' => 'BF',
        'BDI' => 'BI',
        'KHM' => 'KH',
        'CMR' => 'CM',
        'CAN' => 'CA',
        'CPV' => 'CV',
        'CYM' => 'KY',
        'CAF' => 'CF',
        'TCD' => 'TD',
        'CHL' => 'CL',
        'CHN' => 'CN',
        'CXR' => 'CX',
        'CCK' => 'CC',
        'COL' => 'CO',
        'COM' => 'KM',
        'COG' => 'CG',
        'COD' => 'CD',
        'COK' => 'CK',
        'CRI' => 'CR',
        'HRV' => 'HR',
        'CUB' => 'CU',
        'CYP' => 'CY',
        'CZE' => 'CZ',
        'CIV' => 'CI',
        'DNK' => 'DK',
        'DJI' => 'DJ',
        'DMA' => 'DM',
        'DOM' => 'DO',
        'ECU' => 'EC',
        'EGY' => 'EG',
        'SLV' => 'SV',
        'GNQ' => 'GQ',
        'ERI' => 'ER',
        'EST' => 'EE',
        'ETH' => 'ET',
        'FLK' => 'FK',
        'FRO' => 'FO',
        'FJI' => 'FJ',
        'FIN' => 'FI',
        'FRA' => 'FR',
        'GUF' => 'GF',
        'PYF' => 'PF',
        'ATF' => 'TF',
        'GAB' => 'GA',
        'GMB' => 'GM',
        'GEO' => 'GE',
        'DEU' => 'DE',
        'GHA' => 'GH',
        'GIB' => 'GI',
        'GRC' => 'GR',
        'GRL' => 'GL',
        'GRD' => 'GD',
        'GLP' => 'GP',
        'GUM' => 'GU',
        'GTM' => 'GT',
        'GGY' => 'GG',
        'HTI' => 'HT',
        'HMD' => 'HM',
        'VAT' => 'VA',
        'GIN' => 'GN',
        'GNB' => 'GW',
        'HND' => 'HN',
        'HKG' => 'HK',
        'HUN' => 'HU',
        'ISL' => 'IS',
        'IND' => 'IN',
        'IDN' => 'ID',
        'IRN' => 'IR',
        'IRQ' => 'IQ',
        'IRL' => 'IE',
        'IMN' => 'IM',
        'ISR' => 'IL',
        'ITA' => 'IT',
        'JAM' => 'JM',
        'JPN' => 'JP',
        'JEY' => 'JE',
        'JOR' => 'JO',
        'KAZ' => 'KZ',
        'KEN' => 'KE',
        'KIR' => 'KI',
        'KWT' => 'KW',
        'KGZ' => 'KG',
        'LAO' => 'LA',
        'LVA' => 'LV',
        'LBN' => 'LB',
        'LSO' => 'LS',
        'LBR' => 'LR',
        'LBY' => 'LY',
        'LIE' => 'LI',
        'LTU' => 'LT',
        'LUX' => 'LU',
        'MAC' => 'MO',
        'MKD' => 'MK',
        'MDG' => 'MG',
        'MWI' => 'MW',
        'MYS' => 'MY',
        'MDV' => 'MV',
        'MLI' => 'ML',
        'MLT' => 'MT',
        'MHL' => 'MH',
        'MTQ' => 'MQ',
        'MRT' => 'MR',
        'MUS' => 'MU',
        'MYT' => 'YT',
        'MEX' => 'MX',
        'FSM' => 'FM',
        'MDA' => 'MD',
        'MCO' => 'MC',
        'MNG' => 'MN',
        'MNE' => 'ME',
        'MSR' => 'MS',
        'MAR' => 'MA',
        'MOZ' => 'MZ',
        'MMR' => 'MM',
        'NAM' => 'NA',
        'NRU' => 'NR',
        'NPL' => 'NP',
        'NLD' => 'NL',
        'ANT' => 'AN',
        'NCL' => 'NC',
        'NZL' => 'NZ',
        'NIC' => 'NI',
        'NER' => 'NE',
        'NGA' => 'NG',
        'NIU' => 'NU',
        'NFK' => 'NF',
        'PRK' => 'KP',
        'MNP' => 'MP',
        'NOR' => 'NO',
        'OMN' => 'OM',
        'PAK' => 'PK',
        'PLW' => 'PW',
        'PSE' => 'PS',
        'PAN' => 'PA',
        'PNG' => 'PG',
        'PRY' => 'PY',
        'PER' => 'PE',
        'PHL' => 'PH',
        'PCN' => 'PN',
        'POL' => 'PL',
        'PRT' => 'PT',
        'PRI' => 'PR',
        'QAT' => 'QA',
        'ROU' => 'RO',
        'RUS' => 'RU',
        'RWA' => 'RW',
        'REU' => 'RE',
        'BLM' => 'BL',
        'SHN' => 'SH',
        'KNA' => 'KN',
        'LCA' => 'LC',
        'MAF' => 'MF',
        'SPM' => 'PM',
        'WSM' => 'WS',
        'SMR' => 'SM',
        'SAU' => 'SA',
        'SEN' => 'SN',
        'SRB' => 'RS',
        'SYC' => 'SC',
        'SLE' => 'SL',
        'SGP' => 'SG',
        'SVK' => 'SK',
        'SVN' => 'SI',
        'SLB' => 'SB',
        'SOM' => 'SO',
        'ZAF' => 'ZA',
        'SGS' => 'GS',
        'KOR' => 'KR',
        'ESP' => 'ES',
        'LKA' => 'LK',
        'VCT' => 'VC',
        'SDN' => 'SD',
        'SUR' => 'SR',
        'SJM' => 'SJ',
        'SWZ' => 'SZ',
        'SWE' => 'SE',
        'CHE' => 'CH',
        'SYR' => 'SY',
        'STP' => 'ST',
        'TWN' => 'TW',
        'TJK' => 'TJ',
        'TZA' => 'TZ',
        'THA' => 'TH',
        'TLS' => 'TL',
        'TGO' => 'TG',
        'TKL' => 'TK',
        'TON' => 'TO',
        'TTO' => 'TT',
        'TUN' => 'TN',
        'TUR' => 'TR',
        'TKM' => 'TM',
        'TCA' => 'TC',
        'TUV' => 'TV',
        'UMI' => 'UM',
        'VIR' => 'VI',
        'UGA' => 'UG',
        'UKR' => 'UA',
        'ARE' => 'AE',
        'GBR' => 'GB',
        'USA' => 'US',
        'URY' => 'UY',
        'UZB' => 'UZ',
        'VUT' => 'VU',
        'GUY' => 'GY',
        'VEN' => 'VE',
        'VNM' => 'VN',
        'WLF' => 'WF',
        'ESH' => 'EH',
        'YEM' => 'YE',
        'ZMB' => 'ZM',
        'ZWE' => 'ZW',
        'ALA' => 'AX',
    ];

    /**
     * Access key used for the next API call.
     *
     * @var string
     */
    public string $accessKey = '';

    /**
     * Force the sandbox API even for a key without the mp_test_ prefix.
     *
     * @var bool
     */
    public bool $isTestMode = false;

    /**
     * Writes redacted messages to the Mobipaid log.
     *
     * @var Logger
     */
    private Logger $logger;

    /**
     * Mobipaid API client.
     *
     * @var Curl
     */
    private Curl $curl;

    /**
     * Translated country names.
     *
     * @var TranslatedLists
     */
    private TranslatedLists $translatedList;

    /**
     * Magento product metadata.
     *
     * @var ProductMetadataInterface
     */
    private ProductMetadataInterface $productMetadata;

    /**
     * Create the helper.
     *
     * All dependencies are injected, so the helper never
     * uses the object manager directly.
     *
     * @param Context $context Helper context.
     * @param Logger $logger Mobipaid logger.
     * @param Curl $curl Mobipaid API client.
     * @param TranslatedLists $translatedList Translated country names.
     * @param ProductMetadataInterface $productMetadata Magento product metadata.
     * @return void
     */
    public function __construct(
        Context $context,
        Logger $logger,
        Curl $curl,
        TranslatedLists $translatedList,
        ProductMetadataInterface $productMetadata
    ) {
        parent::__construct($context);
        $this->logger = $logger;
        $this->curl = $curl;
        $this->translatedList = $translatedList;
        $this->productMetadata = $productMetadata;
    }

    /**
     * Get the API base URL for the current access key.
     *
     * Keys starting with mp_test_ use the sandbox API,
     * every other key uses the live API.
     *
     * @return string API base URL without a trailing slash.
     */
    public function getApiUrl(): string
    {
        if ($this->isTestMode || Security::isTestKey($this->accessKey)) {
            return self::API_TEST_URL;
        }

        return self::API_LIVE_URL;
    }

    /**
     * Create a Mobipaid payment link.
     *
     * Posts the order to /pos/generate-link; the response holds
     * the payment page URL in long_url.
     *
     * @param array $parameters Payment link request.
     * @return array|false Decoded API response, or false on failure.
     */
    public function getPaymentUrl(array $parameters): array|false
    {
        $url = $this->getApiUrl() . '/pos/generate-link';
        $this->logger->info('Mobipaid payment link request', ['url' => $url, 'parameters' => $parameters]);

        return $this->toArray($this->curl->sendRequest($url, $parameters, $this->accessKey, 'POST'));
    }

    /**
     * Get the merchant's POS link settings.
     *
     * Answers 200 only for an access key the API accepts,
     * so it also checks the key before settings are saved.
     *
     * @return array{status: int, body: array} Status and decoded body.
     */
    public function getPosLink(): array
    {
        return $this->curl->request($this->getApiUrl() . '/pos', [], $this->accessKey);
    }

    /**
     * Create the merchant's POS link.
     *
     * Called when no POS link exists yet; accepts the given currencies
     * with tips, MOTO and the share button turned off.
     *
     * @param string[] $currencies Currencies the POS link accepts.
     * @return array{status: int, body: array} Status and decoded body.
     */
    public function createPosLink(array $currencies): array
    {
        $body = [
            'currency' => array_values($currencies),
            'auto_generate_ref_number' => 0,
            'ref_number_suffix' => 1,
            'ref_number_prefix' => 'MP',
            'tip_enabled' => false,
            'moto_enabled' => false,
            'share_button_enabled' => false,
        ];

        return $this->curl->request($this->getApiUrl() . '/pos', $body, $this->accessKey, 'POST');
    }

    /**
     * Replace the merchant's POS link settings.
     *
     * PUT /pos resets every setting left out of the body,
     * so build the body with PosLink::updateBody().
     *
     * @param array $body Complete POS link settings.
     * @return array{status: int, body: array} Status and decoded body.
     */
    public function updatePosLink(array $body): array
    {
        return $this->curl->request($this->getApiUrl() . '/pos', $body, $this->accessKey, 'PUT');
    }

    /**
     * Refund a Mobipaid payment.
     *
     * The payment ID is checked before it is placed in the URL
     * path, so it cannot change the API route.
     *
     * @param string $paymentId Mobipaid payment ID.
     * @param array $parameters Refund request (amount, email).
     * @return array|false Decoded API response, or false on failure.
     */
    public function doRefund(string $paymentId, array $parameters): array|false
    {
        if (!Security::isValidPaymentId($paymentId)) {
            $this->logger->error('Mobipaid refund blocked: payment ID is missing or malformed');
            return false;
        }

        $url = $this->getApiUrl() . '/refunds/' . rawurlencode($paymentId);
        $this->logger->info('Mobipaid refund request', ['url' => $url, 'parameters' => $parameters]);

        return $this->toArray($this->curl->sendRequest($url, $parameters, $this->accessKey, 'POST'));
    }

    /**
     * Get the ISO alpha-2 code of an alpha-3 country code.
     *
     * Unknown codes return an empty string, so the result can
     * be passed to the translated country list safely.
     *
     * @param string $iso3 ISO 3166-1 alpha-3 code.
     * @return string ISO 3166-1 alpha-2 code, or an empty string.
     */
    public function getCountryIso2(string $iso3): string
    {
        return self::COUNTRY_ISO2[strtoupper($iso3)] ?? '';
    }

    /**
     * Get the translated name of a country.
     *
     * Accepts alpha-2 or alpha-3 codes; anything else
     * returns an empty string.
     *
     * @param string $country ISO 3166-1 alpha-2 or alpha-3 code.
     * @return string Country name, or an empty string.
     */
    public function getCountryName(string $country): string
    {
        if (3 === strlen($country)) {
            $country = $this->getCountryIso2($country);
        }

        if (1 !== preg_match('/^[A-Za-z]{2}$/D', $country)) {
            return '';
        }

        return (string)$this->translatedList->getCountryTranslation(strtoupper($country));
    }

    /**
     * Build the order comment for a gateway response.
     *
     * The gateway message is reduced to short plain text, so it is
     * safe to show in the admin order history.
     *
     * @param array $response Gateway response.
     * @return string Order comment, or an empty string.
     */
    public function getComment(array $response): string
    {
        $message = Security::plainText($response['message'] ?? '');

        return '' === $message ? '' : __('Message') . ' : ' . $message . '. ';
    }

    /**
     * Get the Magento version.
     *
     * Read from the product metadata, for example 2.4.8-p3, and sent
     * nowhere; it is only used for diagnostics.
     *
     * @return string Magento version.
     */
    public function getShopVersion(): string
    {
        return (string)$this->productMetadata->getVersion();
    }

    /**
     * Keep only array API responses.
     *
     * Raw string bodies are never returned by this helper,
     * so callers only have to handle array or false.
     *
     * @param array|string|false $response API client result.
     * @return array|false Decoded response, or false.
     */
    private function toArray(array|string|false $response): array|false
    {
        return is_array($response) ? $response : false;
    }
}
