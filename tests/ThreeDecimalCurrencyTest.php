<?php

namespace Jiannius\Stripe\Tests;

use Jiannius\Stripe\Stripe;
use Mockery;

class ThreeDecimalCurrencyTest extends TestCase
{
    public function test_multiplier_follows_the_currency()
    {
        $stripe = new Stripe;

        $this->assertSame(10, $stripe->toMinorUnits('10', 'JPY'));
        $this->assertSame(1000, $stripe->toMinorUnits('10', 'MYR'));
        $this->assertSame(10000, $stripe->toMinorUnits('10', 'KWD'));
    }

    public function test_every_three_decimal_currency_is_multiplied_by_1000()
    {
        $stripe = new Stripe;

        foreach (['BHD', 'JOD', 'KWD', 'OMR', 'TND', 'kwd'] as $code) {
            $this->assertSame(1234560, $stripe->toMinorUnits('1,234.56', $code), $code);
        }
    }

    public function test_three_decimal_amount_is_rounded_to_the_nearest_ten()
    {
        $stripe = new Stripe;

        $this->assertSame(5120, $stripe->toMinorUnits('5.124', 'KWD'));
        $this->assertSame(5130, $stripe->toMinorUnits('5.125', 'KWD'));
        $this->assertSame(5130, $stripe->toMinorUnits('5.126', 'KWD'));
        // 1.005 * 1000 is 1004.999... as a float; the half must still go up.
        $this->assertSame(1010, $stripe->toMinorUnits(1.005, 'KWD'));
        // Rounded once, from the full amount: not 5.1249 -> 5125 -> 5130.
        $this->assertSame(5120, $stripe->toMinorUnits('5.1249', 'KWD'));
    }

    public function test_two_decimal_currency_is_not_rounded_to_ten()
    {
        $stripe = new Stripe;

        $this->assertSame(513, $stripe->toMinorUnits('5.125', 'MYR'));
        $this->assertSame(123457, $stripe->toMinorUnits('1,234.567', 'USD'));
    }

    public function test_checkout_line_item_three_decimal_currency()
    {
        $sent = null;

        $sessions = Mockery::mock();
        $sessions->shouldReceive('create')
            ->once()
            ->andReturnUsing(function ($params) use (&$sent) {
                $sent = $params;

                return (object) ['id' => 'cs_test', 'url' => 'https://example.test'];
            });

        $client = Mockery::mock();
        $client->checkout = (object) ['sessions' => $sessions];

        $stripe = Mockery::mock(Stripe::class)->makePartial();
        $stripe->shouldReceive('getStripeClient')->andReturn($client);

        $stripe->checkoutSession([
            'line_items' => [
                ['price_data' => ['currency' => 'kwd', 'unit_amount' => '10.00']],
                // No decimal point: already in minor units, passed through as before.
                ['price_data' => ['currency' => 'kwd', 'unit_amount' => '5125']],
            ],
        ]);

        $this->assertSame(10000, $sent['line_items'][0]['price_data']['unit_amount']);
        $this->assertSame(5125, $sent['line_items'][1]['price_data']['unit_amount']);
    }

    public function test_create_once_coupon_three_decimal_currency()
    {
        $coupons = Mockery::mock();
        $coupons->shouldReceive('create')
            ->once()
            ->with(Mockery::on(fn($args) => $args['amount_off'] === 23500 && $args['currency'] === 'bhd'))
            ->andReturn((object) ['id' => 'coupon_bhd']);

        $client = Mockery::mock();
        $client->coupons = $coupons;

        $stripe = Mockery::mock(Stripe::class)->makePartial();
        $stripe->shouldReceive('getStripeClient')->andReturn($client);

        $this->assertSame('coupon_bhd', $stripe->createOnceCoupon(23.5, 'bhd'));
    }

    protected function tearDown() : void
    {
        Mockery::close();
        parent::tearDown();
    }
}
