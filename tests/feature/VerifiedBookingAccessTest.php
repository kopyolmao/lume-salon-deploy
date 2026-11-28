<?php

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Services;

/**
 * @internal
 */
final class VerifiedBookingAccessTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $refresh = true;
    protected $namespace = 'App';

    private const CSRF = 'cccccccccccccccccccccccccccccccc';

    protected function tearDown(): void
    {
        service('superglobals')->unsetCookie('csrf_cookie_name');
        Services::resetSingle('security');

        parent::tearDown();
    }

    public function testUnverifiedCustomerCannotOpenBooking(): void
    {
        $userId = $this->insertUser(null);

        $result = $this->withSession($this->sessionFor($userId))->get('book');

        $result->assertRedirectTo('/verify-email');
    }

    public function testVerifiedCustomerCanOpenBooking(): void
    {
        $userId = $this->insertUser(date('Y-m-d H:i:s'));

        $result = $this->withSession($this->sessionFor($userId))->get('book');

        $result->assertStatus(200);
    }

    public function testVisitAvailabilityEndpointReturnsEmptyWithoutRosteredStylists(): void
    {
        $userId = $this->insertUser(date('Y-m-d H:i:s'));
        $serviceId = $this->insertService();
        $date = date('Y-m-d', strtotime('+1 day'));

        $session = array_merge($this->sessionFor($userId), ['booking_cart_service_ids' => [$serviceId]]);
        $result = $this->withSession($session)
            ->get('book/visit/availability?service_id=' . $serviceId . '&date=' . $date);

        $result->assertStatus(200);
        $payload = json_decode($result->response()->getBody(), true);

        $this->assertSame([], $payload['stylists']);
        $this->assertSame([], $payload['times']);
    }

    public function testVisitPlannerListsServiceAddons(): void
    {
        $userId = $this->insertUser(date('Y-m-d H:i:s'));
        $serviceId = $this->insertService();
        $now = date('Y-m-d H:i:s');

        $this->db->table('service_addons')->insert([
            'service_id' => $serviceId,
            'name' => 'Hair gloss',
            'price' => 300.00,
            'duration_minutes' => 20,
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $session = array_merge($this->sessionFor($userId), ['booking_cart_service_ids' => [$serviceId]]);
        $result = $this->withSession($session)->get('book/visit');

        $result->assertStatus(200);
        $result->assertSee('Hair gloss');
        $result->assertSee('sessions[0][addon_ids][]');
        $result->assertSee('Any available');
        $result->assertSee('sessions[0][stylist_id]');
        $result->assertSee('book/visit/availability');

        $body = $result->response()->getBody();
        $this->assertStringContainsString('data-summary-stylist', $body);
        $this->assertStringContainsString('data-summary-window', $body);
    }

    public function testGuestCanSelectAnActiveServiceFromLogin(): void
    {
        $serviceId = $this->insertService();

        $result = $this->get('login?service_id=' . $serviceId);

        $result->assertStatus(200);
        $body = $result->response()->getBody();
        $this->assertStringContainsString('Selected service', $body);
        $this->assertStringContainsString('Fragment Test', $body);
        $this->assertStringContainsString('register?service_id=' . $serviceId, $body);

        $register = $this->get('register?service_id=' . $serviceId);
        $this->assertStringContainsString('booking for Fragment Test after email verification', $register->response()->getBody());
        $this->assertStringContainsString('login?service_id=' . $serviceId, $register->response()->getBody());
    }

    public function testGuestCanAddServiceWithoutReloadingTheLoginMenu(): void
    {
        $serviceId = $this->insertService();

        service('superglobals')->setCookie('csrf_cookie_name', self::CSRF);
        Services::resetSingle('security');

        $result = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('book/cart/add', [
                'csrf_test_name' => self::CSRF,
                'service_id' => $serviceId,
                'cart_context' => 'login',
            ]);

        $result->assertStatus(200);
        $payload = json_decode($result->response()->getBody(), true);

        $this->assertSame([$serviceId], $payload['cartIds']);
        $this->assertStringContainsString('Fragment Test', $payload['summaryHtml']);
        $this->assertSame('csrf_test_name', $payload['csrfName']);
        $this->assertNotSame('', $payload['csrfHash']);
    }

    public function testGuestCanRemoveServiceWithoutReloadingTheLandingMenu(): void
    {
        $serviceId = $this->insertService();

        service('superglobals')->setCookie('csrf_cookie_name', self::CSRF);
        Services::resetSingle('security');

        $result = $this->withSession(['booking_cart_service_ids' => [$serviceId]])
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('book/cart/remove', [
                'csrf_test_name' => self::CSRF,
                'service_id' => $serviceId,
                'cart_context' => 'landing',
            ]);

        $result->assertStatus(200);
        $payload = json_decode($result->response()->getBody(), true);

        $this->assertSame([], $payload['cartIds']);
        $this->assertStringContainsString('No services selected yet.', $payload['summaryHtml']);
    }

    public function testGuestCartSurvivesLoginAndOpensCheckout(): void
    {
        $userId = $this->insertUser(date('Y-m-d H:i:s'));
        $email = $this->db->table('users')->where('id', $userId)->get()->getRowArray()['email'];
        $serviceId = $this->insertService();

        service('superglobals')->setCookie('csrf_cookie_name', self::CSRF);
        Services::resetSingle('security');

        $result = $this->withSession(['booking_cart_service_ids' => [$serviceId]])
            ->post('login', [
                'csrf_test_name' => self::CSRF,
                'email' => $email,
                'password' => 'secret',
            ]);

        $result->assertRedirectTo('/book/visit');
        $this->assertSame($userId, (int) session('user_id'));
        $this->assertSame([$serviceId], session('booking_cart_service_ids'));

        $visitSession = array_merge($this->sessionFor($userId), ['booking_cart_service_ids' => [$serviceId]]);
        $page = $this->withSession($visitSession)->get('book/visit');

        $page->assertStatus(200);
        $page->assertSee('Fragment Test');
    }

    public function testLandingReflectsExistingCartForSignedInCustomer(): void
    {
        $userId = $this->insertUser(date('Y-m-d H:i:s'));
        $serviceId = $this->insertService();
        $session = array_merge($this->sessionFor($userId), ['booking_cart_service_ids' => [$serviceId]]);

        $result = $this->withSession($session)->get('/');

        $result->assertStatus(200);
        $body = $result->response()->getBody();
        $this->assertStringContainsString('data-cart-context="landing" data-in-cart="1" hidden', $body);
        $this->assertStringContainsString('In your visit', $body);
        $this->assertStringContainsString('data-cart-action="remove"', $body);
        $this->assertStringContainsString('Remove from visit', $body);
        $this->assertStringContainsString('Continue to checkout', $body);
        $this->assertStringContainsString('₱500.00', $body);
    }

    public function testLandingCartSyncsAfterAjaxAddAndRemove(): void
    {
        $userId = $this->insertUser(date('Y-m-d H:i:s'));
        $serviceId = $this->insertService();

        service('superglobals')->setCookie('csrf_cookie_name', self::CSRF);
        Services::resetSingle('security');

        $add = $this->withSession($this->sessionFor($userId))
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('book/cart/add', [
                'csrf_test_name' => self::CSRF,
                'service_id' => $serviceId,
                'cart_context' => 'landing',
            ]);

        $add->assertStatus(200);
        $addPayload = json_decode($add->response()->getBody(), true);
        $this->assertSame([$serviceId], $addPayload['cartIds']);
        $this->assertStringContainsString('Continue to checkout', $addPayload['summaryHtml']);

        $session = array_merge($this->sessionFor($userId), [
            'booking_cart_service_ids' => session('booking_cart_service_ids'),
        ]);
        $inCartBody = $this->withSession($session)->get('/')->response()->getBody();
        $this->assertStringContainsString('data-cart-context="landing" data-in-cart="1" hidden', $inCartBody);
        $this->assertStringContainsString('data-cart-action="remove"', $inCartBody);

        service('superglobals')->setCookie('csrf_cookie_name', $addPayload['csrfHash']);
        Services::resetSingle('security');

        $remove = $this->withSession($session)
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('book/cart/remove', [
                'csrf_test_name' => $addPayload['csrfHash'],
                'service_id' => $serviceId,
                'cart_context' => 'landing',
            ]);

        $remove->assertStatus(200);
        $this->assertSame([], json_decode($remove->response()->getBody(), true)['cartIds']);

        $emptyBody = $this->withSession($this->sessionFor($userId))->get('/')->response()->getBody();
        $this->assertStringContainsString('data-cart-context="landing" data-in-cart="0"', $emptyBody);
        $this->assertStringContainsString('data-cart-action="remove" hidden', $emptyBody);
    }

    public function testVerifiedCustomerCanAddAndRemoveServiceWithoutReloadingBookingMenu(): void
    {
        $serviceId = $this->insertService();
        $userId = $this->insertUser(date('Y-m-d H:i:s'));

        service('superglobals')->setCookie('csrf_cookie_name', self::CSRF);
        Services::resetSingle('security');

        $add = $this->withSession($this->sessionFor($userId))
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('book/cart/add', [
                'csrf_test_name' => self::CSRF,
                'service_id' => $serviceId,
                'cart_context' => 'booking',
            ]);

        $add->assertStatus(200);
        $addPayload = json_decode($add->response()->getBody(), true);
        $this->assertSame([$serviceId], $addPayload['cartIds']);
        $this->assertStringContainsString('Fragment Test', $addPayload['summaryHtml']);
        $this->assertStringContainsString('Choose dates &amp; times', $addPayload['summaryHtml']);

        service('superglobals')->setCookie('csrf_cookie_name', $addPayload['csrfHash']);
        Services::resetSingle('security');

        $remove = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('book/cart/remove', [
                'csrf_test_name' => $addPayload['csrfHash'],
                'service_id' => $serviceId,
                'cart_context' => 'booking',
            ]);

        $remove->assertStatus(200);
        $removePayload = json_decode($remove->response()->getBody(), true);
        $this->assertSame([], $removePayload['cartIds']);
        $this->assertStringNotContainsString('Fragment Test', $removePayload['summaryHtml']);
    }

    public function testVerifiedLoginContinuesToSelectedService(): void
    {
        $serviceId = $this->insertService();
        $userId = $this->insertUser(date('Y-m-d H:i:s'));
        $email = $this->db->table('users')->where('id', $userId)->get()->getRowArray()['email'];

        service('superglobals')->setCookie('csrf_cookie_name', self::CSRF);
        Services::resetSingle('security');

        $result = $this->post('login', [
            'csrf_test_name' => self::CSRF,
            'email' => $email,
            'password' => 'secret',
            'service_id' => $serviceId,
        ]);

        $result->assertRedirectTo('/book/visit');
    }

    public function testVerifiedLoginWithoutServiceSelectionSucceeds(): void
    {
        $userId = $this->insertUser(date('Y-m-d H:i:s'));
        $email = $this->db->table('users')->where('id', $userId)->get()->getRowArray()['email'];

        service('superglobals')->setCookie('csrf_cookie_name', self::CSRF);
        Services::resetSingle('security');

        $result = $this->post('login', [
            'csrf_test_name' => self::CSRF,
            'email' => $email,
            'password' => 'secret',
        ]);

        $result->assertRedirectTo('/dashboard');
    }

    public function testUnverifiedCustomerCannotLoadTimesFragment(): void
    {
        $userId = $this->insertUser(null);

        $result = $this->withSession($this->sessionFor($userId))
            ->get('book/1/times?date=' . date('Y-m-d', strtotime('+1 day')));

        $result->assertRedirectTo('/verify-email');
    }

    public function testTimesFragmentRejectsUnknownService(): void
    {
        $userId = $this->insertUser(date('Y-m-d H:i:s'));

        $result = $this->withSession($this->sessionFor($userId))
            ->get('book/999999/times?date=' . date('Y-m-d', strtotime('+1 day')));

        $result->assertStatus(404);
    }

    public function testTimesFragmentRendersForKnownService(): void
    {
        $userId = $this->insertUser(date('Y-m-d H:i:s'));
        $serviceId = $this->insertService();

        $result = $this->withSession($this->sessionFor($userId))
            ->get('book/' . $serviceId . '/times?date=' . date('Y-m-d', strtotime('+1 day')));

        $result->assertStatus(200);
        $result->assertSee('No stylist is rostered');
    }

    public function testBookingMenuShowsAddonPickerOnServiceCards(): void
    {
        $userId = $this->insertUser(date('Y-m-d H:i:s'));
        $this->insertServiceWithAddon();

        $result = $this->withSession($this->sessionFor($userId))->get('book');

        $result->assertStatus(200);
        $result->assertSee('Choose add-ons');
        $result->assertSee('addon_ids[]');

        $body = $result->response()->getBody();
        $this->assertStringContainsString('class="service-addons-popover"', $body);
        $this->assertMatchesRegularExpression('/name="addon_ids\[\]"[^>]*disabled/', $body);
        $this->assertStringContainsString('Add this service first.', $body);
        $this->assertStringNotContainsString('data-addons-hint hidden', $body);
        $this->assertStringContainsString('popover="manual"', $body);
        $this->assertStringContainsString('data-cart-status hidden', $body);
        $this->assertStringContainsString('class="cart-status"', $body);
        $this->assertStringContainsString('class="booking-cart-layout"', $body);
        $this->assertStringContainsString('class="booking-cart-aside"', $body);
        $this->assertStringContainsString('ORDER SUMMARY', $body);
        $this->assertStringContainsString('aria-expanded="false"', $body);
        $this->assertStringNotContainsString('data-open-on-load', $body);
        $this->assertStringNotContainsString('checked', $body);
    }

    public function testBookingMenuOpensAddonPickerWhenServiceHasSavedSelection(): void
    {
        $userId = $this->insertUser(date('Y-m-d H:i:s'));
        [$serviceId, $addonId] = $this->insertServiceWithAddon();

        $session = array_merge($this->sessionFor($userId), [
            'booking_cart_service_ids' => [$serviceId],
            'booking_cart_addons' => [$serviceId => [$addonId]],
        ]);
        $result = $this->withSession($session)->get('book');

        $result->assertStatus(200);

        $body = $result->response()->getBody();
        $this->assertStringContainsString('data-open-on-load', $body);
        $this->assertStringContainsString('checked', $body);
    }

    public function testBookingMenuSavesSelectedAddonsForTheVisit(): void
    {
        $userId = $this->insertUser(date('Y-m-d H:i:s'));
        [$serviceId, $addonId] = $this->insertServiceWithAddon();

        service('superglobals')->setCookie('csrf_cookie_name', self::CSRF);
        Services::resetSingle('security');

        $result = $this->withSession($this->sessionFor($userId))->post('book/cart/add', [
            'csrf_test_name' => self::CSRF,
            'service_id' => $serviceId,
            'cart_context' => 'booking',
            'addon_ids' => [$addonId],
        ]);

        $result->assertRedirectTo('/book');
        $this->assertSame([$serviceId => [$addonId]], session('booking_cart_addons'));
    }

    public function testBookingMenuAjaxAddonSaveKeepsSelectionOpenAndSummary(): void
    {
        $userId = $this->insertUser(date('Y-m-d H:i:s'));
        [$serviceId, $addonId] = $this->insertServiceWithAddon();

        service('superglobals')->setCookie('csrf_cookie_name', self::CSRF);
        Services::resetSingle('security');

        $result = $this->withSession($this->sessionFor($userId))
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('book/cart/add', [
                'csrf_test_name' => self::CSRF,
                'service_id' => $serviceId,
                'cart_context' => 'booking',
                'addon_ids' => [$addonId],
            ]);

        $result->assertStatus(200);
        $payload = json_decode($result->response()->getBody(), true);

        $this->assertSame([$serviceId], $payload['cartIds']);
        $this->assertStringContainsString('<span>Add-ons</span>', $payload['summaryHtml']);
        $this->assertStringContainsString('<strong>₱300.00</strong>', $payload['summaryHtml']);
        $this->assertSame([$serviceId => [$addonId]], session('booking_cart_addons'));

        $session = array_merge($this->sessionFor($userId), [
            'booking_cart_service_ids' => session('booking_cart_service_ids'),
            'booking_cart_addons' => session('booking_cart_addons'),
        ]);
        $page = $this->withSession($session)->get('book');
        $body = $page->response()->getBody();

        $this->assertStringContainsString('data-open-on-load', $body);
        $this->assertStringContainsString('checked', $body);
        $this->assertStringContainsString('data-cart-form', $body);
        $this->assertStringContainsString('data-in-cart="1"', $body);
        $this->assertMatchesRegularExpression('/<span class="service-in-cart" data-cart-in-cart\s*>\s*In your visit/', $body);
        $this->assertStringContainsString('<noscript>', $body);
        $this->assertStringContainsString('Save add-ons', $body);
        $this->assertStringContainsString('service-addons-popover', $body);
        $this->assertStringContainsString('services-grid', $body);
        $this->assertGreaterThan(0, substr_count($body, 'data-addons-hint hidden'));
        $this->assertGreaterThan(
            substr_count($body, 'data-addons-hint hidden'),
            substr_count($body, 'data-addons-hint')
        );

        service('superglobals')->setCookie('csrf_cookie_name', $payload['csrfHash']);
        Services::resetSingle('security');

        $remove = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('book/cart/remove', [
                'csrf_test_name' => $payload['csrfHash'],
                'service_id' => $serviceId,
                'cart_context' => 'booking',
            ]);

        $remove->assertStatus(200);
        $this->assertSame([], session('booking_cart_service_ids'));
        $this->assertSame([], session('booking_cart_addons'));
        $this->assertStringNotContainsString('add-ons', json_decode($remove->response()->getBody(), true)['summaryHtml']);

        $removedSession = array_merge($this->sessionFor($userId), [
            'booking_cart_service_ids' => session('booking_cart_service_ids'),
            'booking_cart_addons' => session('booking_cart_addons'),
        ]);
        $removedBody = $this->withSession($removedSession)->get('book')->response()->getBody();
        $this->assertStringNotContainsString('data-addons-hint hidden', $removedBody);
        $this->assertMatchesRegularExpression('/name="addon_ids\[\]"[^>]*disabled/', $removedBody);
    }

    public function testBookingMenuKeepsUnaddedAddonSelectionAsDraft(): void
    {
        $userId = $this->insertUser(date('Y-m-d H:i:s'));
        $this->insertServiceWithAddon();

        $result = $this->withSession($this->sessionFor($userId))->get('book');

        $result->assertStatus(200);
        $this->assertEmpty(session('booking_cart_addons'));
        $this->assertEmpty(session('booking_cart_service_ids'));

        $body = $result->response()->getBody();
        $this->assertStringContainsString('data-in-cart="0"', $body);
        $this->assertStringContainsString('name="addon_ids[]"', $body);
        $this->assertMatchesRegularExpression('/data-cart-in-cart\s+hidden/', $body);
        $this->assertStringNotContainsString('<noscript>', $body);
        $this->assertStringNotContainsString('checked', $body);
    }

    public function testBookingMenuAjaxAddonDeselectClearsSavedAddons(): void
    {
        $userId = $this->insertUser(date('Y-m-d H:i:s'));
        [$serviceId, $addonId] = $this->insertServiceWithAddon();

        service('superglobals')->setCookie('csrf_cookie_name', self::CSRF);
        Services::resetSingle('security');

        $add = $this->withSession($this->sessionFor($userId))
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('book/cart/add', [
                'csrf_test_name' => self::CSRF,
                'service_id' => $serviceId,
                'cart_context' => 'booking',
                'addon_ids' => [$addonId],
            ]);

        $add->assertStatus(200);
        $this->assertSame([$serviceId => [$addonId]], session('booking_cart_addons'));

        $payload = json_decode($add->response()->getBody(), true);
        service('superglobals')->setCookie('csrf_cookie_name', $payload['csrfHash']);
        Services::resetSingle('security');

        $session = array_merge($this->sessionFor($userId), [
            'booking_cart_service_ids' => session('booking_cart_service_ids'),
            'booking_cart_addons' => session('booking_cart_addons'),
        ]);

        $save = $this->withSession($session)
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('book/cart/add', [
                'csrf_test_name' => $payload['csrfHash'],
                'service_id' => $serviceId,
                'cart_context' => 'booking',
                'addon_ids' => [],
            ]);

        $save->assertStatus(200);
        $saved = json_decode($save->response()->getBody(), true);

        $this->assertSame('Add-ons updated.', $saved['message']);
        $this->assertSame([$serviceId], $saved['cartIds']);
        $this->assertSame([], session('booking_cart_addons'));
        $this->assertStringNotContainsString('add-ons', $saved['summaryHtml']);
    }

    private function insertServiceWithAddon(): array
    {
        $serviceId = $this->insertService();
        $now = date('Y-m-d H:i:s');

        $this->db->table('service_addons')->insert([
            'service_id' => $serviceId,
            'name' => 'Hair gloss',
            'price' => 300.00,
            'duration_minutes' => 20,
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return [$serviceId, (int) $this->db->insertID()];
    }

    private function insertService(): int
    {
        $now = date('Y-m-d H:i:s');

        $this->db->table('services')->insert([
            'name' => 'Fragment Test',
            'slug' => 'fragment-' . uniqid(),
            'description' => 'Test service',
            'duration_minutes' => 30,
            'price' => 500.00,
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return (int) $this->db->insertID();
    }

    private function insertUser(?string $verifiedAt): int
    {
        $now = date('Y-m-d H:i:s');

        $this->db->table('users')->insert([
            'first_name' => 'Test',
            'last_name' => 'Customer',
            'email' => 'filter-' . uniqid() . '@example.test',
            'phone' => '09170000000',
            'password_hash' => password_hash('secret', PASSWORD_DEFAULT),
            'role' => 'customer',
            'is_active' => 1,
            'email_verified_at' => $verifiedAt,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return (int) $this->db->insertID();
    }

    /**
     * @return array<string, mixed>
     */
    private function sessionFor(int $userId): array
    {
        return [
            'user_id' => $userId,
            'user_name' => 'Test Customer',
            'role' => 'customer',
            'email_verified' => false,
        ];
    }
}
