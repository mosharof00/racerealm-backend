<?php

use App\Models\User;
use App\Services\Payments\StripeGateway;
use Database\Seeders\LocalRaceDemoSeeder;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Ecommerce\Models\Order;
use Modules\Ecommerce\Models\ShopItem;
use Modules\Ecommerce\Models\ShopItemVariation;
use Modules\Ecommerce\Services\CheckoutService;
use Tests\Support\FakeStripeGateway;

beforeEach(function (): void {
    config(['auth.demo_password' => Str::random(24), 'services.stripe.key' => 'pk_test_fake']);
    $this->seed(LocalRaceDemoSeeder::class);

    $this->stripe = new FakeStripeGateway;
    $this->app->instance(StripeGateway::class, $this->stripe);

    $this->buyer = User::query()->where('email', 'participant@racerealm.test')->firstOrFail();
    $this->actingAs($this->buyer, 'api');
});

function address(): array
{
    return [
        'name' => 'Pat Runner', 'phone' => '+1 559 555 0100', 'address_line' => '1 Main St',
        'city' => 'Visalia', 'state' => 'CA', 'postal_code' => '93291', 'country' => 'US',
    ];
}

function checkout(array $body): TestResponse
{
    return test()->postJson('/api/v1/checkout', $body + ['shipping_address' => address()]);
}

function stock(string $sku): int
{
    return (int) (ShopItemVariation::query()->where('sku', $sku)->value('stock_quantity')
        ?? ShopItem::query()->where('sku', $sku)->value('stock_quantity'));
}

test('product details show each choice with its stock and the wishlist state', function (): void {
    $this->postJson('/api/v1/wishlist/local-finisher-tee')->assertOk()->assertJsonPath('data.is_wishlisted', true);

    $response = $this->getJson('/api/v1/shop/items/local-finisher-tee')->assertOk()
        ->assertJsonPath('data.item.is_wishlisted', true)
        ->assertJsonPath('data.item.in_stock', true)
        ->assertJsonCount(6, 'data.item.variations');

    $soldOut = collect($response->json('data.item.variations'))->firstWhere('sku', 'LOCAL-TEE-L-BLUE');
    expect($soldOut['in_stock'])->toBeFalse()
        ->and($soldOut['available_quantity'])->toBe(0)
        ->and($soldOut['final_price'])->toBe('32.00');
});

test('the cart refuses more than is in stock and sold-out choices', function (): void {
    $this->postJson('/api/v1/cart/items', ['sku' => 'LOCAL-TEE-L-BLUE'])
        ->assertStatus(422)->assertJsonFragment(['message' => '"Finisher Tee" is out of stock.']);

    $this->postJson('/api/v1/cart/items', ['sku' => 'LOCAL-TEE-M-BLACK', 'quantity' => 4])->assertOk();
    $this->postJson('/api/v1/cart/items', ['sku' => 'LOCAL-TEE-M-BLACK', 'quantity' => 2])
        ->assertStatus(422)->assertJsonFragment(['message' => 'Only 5 of "Finisher Tee" left.']);
    $this->putJson('/api/v1/cart/items/LOCAL-TEE-M-BLACK', ['quantity' => 6])->assertStatus(422);

    $this->postJson('/api/v1/cart/items', ['sku' => 'LOCAL-CAP'])->assertOk()
        ->assertJsonCount(2, 'data.items')
        ->assertJsonPath('data.order_info.sub_total_amount', '140.00')
        ->assertJsonPath('data.order_info.grand_total_amount', '140.00')
        ->assertJsonPath('data.order_info.point_discount_available', '100.00')
        ->assertJsonPath('data.order_info.total_points_price', 1400)
        ->assertJsonPath('data.points_balance', 1000)
        ->assertJsonPath('data.payment_options.card', true)
        ->assertJsonPath('data.payment_options.points', true)
        ->assertJsonPath('data.payment_options.points_affordable', false);
});

test('a card order is paid only when Stripe confirms it, exactly once', function (): void {
    $this->postJson('/api/v1/cart/items', ['sku' => 'LOCAL-TEE-S-BLUE', 'quantity' => 2])->assertOk();

    $start = checkout(['payment_method' => 'stripe'])->assertCreated()
        ->assertJsonPath('data.requires_payment', true)
        ->assertJsonPath('data.order.payment_status', 'unpaid')
        ->assertJsonPath('data.order.total', '60.00')
        ->assertJsonPath('data.publishable_key', 'pk_test_fake');
    $uid = $start->json('data.order.uid');
    $intentId = $start->json('data.payment_intent_id');

    expect($this->stripe->created)->toBe(1)
        ->and($this->stripe->intents[$intentId]['amount'])->toBe(6000)
        ->and(stock('LOCAL-TEE-S-BLUE'))->toBe(5);

    // Not paid yet: hidden from the order list, and confirm refuses.
    $this->getJson('/api/v1/orders')->assertOk()->assertJsonCount(0, 'data.orders');
    $this->postJson("/api/v1/orders/{$uid}/confirm-payment")->assertStatus(422);

    $this->stripe->setStatus($intentId, 'succeeded');
    $this->postJson("/api/v1/orders/{$uid}/confirm-payment")->assertOk()
        ->assertJsonPath('data.payment_status', 'paid')
        ->assertJsonPath('data.status', 'processing');

    // The webhook arriving afterwards changes nothing.
    app(CheckoutService::class)->handleStripeWebhookEvent(json_decode(json_encode([
        'type' => 'payment_intent.succeeded',
        'data' => ['object' => ['id' => $intentId, 'amount' => 6000, 'metadata' => ['order_uid' => $uid]]],
    ])));
    $this->postJson("/api/v1/orders/{$uid}/confirm-payment")->assertOk();

    expect(stock('LOCAL-TEE-S-BLUE'))->toBe(3)
        ->and($this->buyer->fresh()->points_balance)->toBe(1000);
    $this->getJson('/api/v1/cart')->assertJsonCount(0, 'data.items');
    $this->getJson('/api/v1/orders')->assertJsonCount(1, 'data.orders')
        ->assertJsonPath('data.orders.0.items.0.name', 'Finisher Tee (S, Blue)');

    // Another buyer can't see or confirm it.
    $this->actingAs(User::query()->where('email', 'runner102@racerealm.test')->firstOrFail(), 'api');
    $this->postJson("/api/v1/orders/{$uid}/confirm-payment")->assertNotFound();
    $this->getJson("/api/v1/orders/{$uid}")->assertNotFound();
});

test('points are used toward a card order only when the buyer asks', function (): void {
    $start = checkout([
        'payment_method' => 'stripe',
        'use_points' => true,
        'sku' => [['code' => 'LOCAL-CAP', 'quantity' => 2]],
    ])->assertCreated()->assertJsonPath('data.order.total', '0.00')->assertJsonPath('data.requires_payment', false);

    // 1000 points cover the $40 in full: 400 points are used, nothing is charged.
    expect($this->stripe->created)->toBe(0)
        ->and($start->json('data.order.points_used'))->toBe(400)
        ->and($start->json('data.order.payment_status'))->toBe('paid')
        ->and($this->buyer->fresh()->points_balance)->toBe(600)
        ->and(stock('LOCAL-CAP'))->toBe(23);
});

test('paying with points needs enough points and a points price on every item', function (): void {
    checkout(['payment_method' => 'points', 'sku' => [['code' => 'LOCAL-CAP', 'quantity' => 6]]])
        ->assertStatus(422)->assertJsonFragment(['message' => 'You need 1200 points and have 1000.']);

    ShopItem::query()->where('sku', 'LOCAL-CAP')->update(['points_price' => null]);
    checkout(['payment_method' => 'points', 'sku' => [['code' => 'LOCAL-CAP']]])
        ->assertStatus(422)->assertJsonFragment(['message' => '"Race Realm Cap" can\'t be bought with points.']);

    checkout(['payment_method' => 'points', 'sku' => [['code' => 'LOCAL-TEE-M-BLUE', 'quantity' => 3]]])
        ->assertCreated()
        ->assertJsonPath('data.order.payment_status', 'paid')
        ->assertJsonPath('data.order.points_used', 900);

    expect($this->buyer->fresh()->points_balance)->toBe(100)
        ->and(stock('LOCAL-TEE-M-BLUE'))->toBe(2);
});

test('checkout needs a delivery address and refuses sold-out items', function (): void {
    $this->postJson('/api/v1/checkout', ['payment_method' => 'stripe', 'sku' => [['code' => 'LOCAL-CAP']]])
        ->assertStatus(422);

    checkout(['payment_method' => 'stripe', 'sku' => [['code' => 'LOCAL-TEE-L-BLUE']]])
        ->assertStatus(422)->assertJsonFragment(['message' => '"Finisher Tee" is out of stock.']);

    expect(Order::query()->count())->toBe(0);
});
