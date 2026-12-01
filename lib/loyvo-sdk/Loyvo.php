<?php
// Bundled Loyvo PHP SDK (bin/bundle-sdk.sh). It never prints output; the plugin escapes messages where it shows them.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped, WordPress.WP.AlternativeFunctions.rand_mt_rand

namespace LoyvoWooVendor\Loyvo;

use LoyvoWooVendor\Loyvo\Http\Client;
use LoyvoWooVendor\Loyvo\Resources\Campaigns;
use LoyvoWooVendor\Loyvo\Resources\CardTemplates;
use LoyvoWooVendor\Loyvo\Resources\Loyalty;
use LoyvoWooVendor\Loyvo\Resources\Passes;
use LoyvoWooVendor\Loyvo\Resources\Pos;
use LoyvoWooVendor\Loyvo\Resources\SenderIds;
use LoyvoWooVendor\Loyvo\Resources\Sms;

/**
 * The Loyvo API: SMS, Loyalty and Wallet with one API key.
 *
 *     $loyvo = new \LoyvoWooVendor\Loyvo\Loyvo(['apiKey' => getenv('LOYVO_API_KEY')]);
 *     $loyvo->sms->send(['from' => 'QUBA', 'to' => '0771234567', 'message' => 'Hi!']);
 *
 * Options: apiKey (default: LOYVO_API_KEY), baseUrl, timeout (seconds, default 30),
 * maxRetries (default 2), transport (a \LoyvoWooVendor\Loyvo\Http\Transport).
 */
final class Loyvo
{
    /** @var Sms */
    public $sms;
    /** @var Campaigns */
    public $campaigns;
    /** @var SenderIds */
    public $senderIds;
    /** @var Pos */
    public $pos;
    /** @var Passes */
    public $passes;
    /** @var CardTemplates */
    public $cardTemplates;
    /** @var Loyalty */
    public $loyalty;
    /** @var Client */
    private $http;

    /** @param array<string, mixed> $options */
    public function __construct(array $options = [])
    {
        $this->http = new Client($options);
        $this->sms = new Sms($this->http);
        $this->campaigns = new Campaigns($this->http);
        $this->senderIds = new SenderIds($this->http);
        $this->pos = new Pos($this->http);
        $this->passes = new Passes($this->http);
        $this->cardTemplates = new CardTemplates($this->http);
        $this->loyalty = new Loyalty($this->http);
    }

    /** True for lvo_test_ keys: SMS is free and never delivered; Loyalty and Wallet refuse them. */
    public function isTest(): bool
    {
        return strpos($this->http->apiKey, 'lvo_test_') === 0;
    }

    /**
     * Which organisation this key belongs to, live or test, and what it may do.
     * @return array{key_id: string, env: string, scopes: string[], org: array{id: string, name: string}, products: string[]}
     */
    public function whoami(): array
    {
        return $this->http->request('GET', '/v1/key');
    }

    /** Your SMS credits. @return array<string, mixed> credits, currency, ... */
    public function balance(): array
    {
        return $this->http->request('GET', '/v1/balance');
    }
}
