<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\Charge;
use App\Models\Country;
use App\Models\FeeRule;
use App\Models\Group;
use App\Models\Order;
use App\Models\Provider;
use App\Models\ServiceOrder;
use App\Models\SubGroup;
use App\Models\TypeUser;
use App\Models\User;
use App\Models\UserStatus;
use App\Support\PaymentOrigin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Origen del pago: PideAca tiene que saber desde que aplicacion (web o
 * movil) y desde que ventana se lanzo el cobro, para devolver al usuario a
 * esa misma pantalla cuando el pago termina de procesarse.
 */
class PaymentOriginTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    private User $providerUser;

    private Provider $provider;

    private SubGroup $subgroup;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('services.mercadopago.access_token', 'APP-TOKEN');
        Config::set('services.mercadopago.app_id', 'TEST-APP');
        Config::set('services.mercadopago.client_secret', 'TEST-SECRET');

        Http::fake([
            '*/v1/payments/search*' => Http::response(['results' => []], 200),
        ]);

        $clientType = TypeUser::firstOrCreate(['description' => 'Cliente']);
        $providerType = TypeUser::firstOrCreate(['description' => 'Prestador']);
        $status = UserStatus::firstOrCreate(['status' => 'Activo']);

        $this->customer = User::create([
            'name' => 'Cliente Origen',
            'email' => 'origen-cliente-'.uniqid().'@example.com',
            'type_user_id' => $clientType->id,
            'user_status_id' => $status->id,
            'password' => 'secret123',
        ]);

        $this->providerUser = User::create([
            'name' => 'Prestador Origen',
            'email' => 'origen-prestador-'.uniqid().'@example.com',
            'type_user_id' => $providerType->id,
            'user_status_id' => $status->id,
            'password' => 'secret123',
        ]);

        $this->provider = Provider::create([
            'user_id' => $this->providerUser->id,
            'business_name' => 'Casa Origen',
            'is_active' => true,
        ]);

        $group = Group::firstOrCreate(['description' => 'Servicios del Hogar & Bienestar']);
        config(['catalog.service_group_id' => $group->id]);

        $this->subgroup = SubGroup::firstOrCreate(
            ['description' => 'Plomeros Origen', 'group_id' => $group->id]
        );

        $this->provider->subgroups()->attach($this->subgroup->id);
    }

    public function test_el_cobro_guarda_la_aplicacion_y_la_pantalla_de_origen(): void
    {
        FeeRule::create([
            'module' => 'mercado', 'country' => 'AR', 'currency' => 'ARS',
            'percent' => 1, 'fixed_fee' => 0, 'min_fee' => 0, 'active' => true,
        ]);

        [$client, $order] = $this->makeMarketOrder(10000);

        Http::fake([
            '*/checkout/preferences' => Http::response(['id' => 'PREF-ORIGIN', 'init_point' => 'https://mp/init'], 201),
        ]);

        $this->actingAs($client, 'sanctum')
            ->postJson('/api/mobile/v1/checkout/mercadopago/start', [
                'order_type' => 'order',
                'order_id' => $order->id,
                'screen' => PaymentOrigin::SCREEN_COMERCIO_DETAIL,
                'ref' => (string) $this->provider->id,
            ])
            ->assertOk();

        $charge = Charge::where('order_type', 'order')->where('order_id', $order->id)->first();

        $this->assertNotNull($charge);
        $this->assertSame(PaymentOrigin::APP_MOBILE, $charge->origin_app);
        $this->assertSame(PaymentOrigin::SCREEN_COMERCIO_DETAIL, $charge->origin_screen);
        $this->assertSame((string) $this->provider->id, $charge->origin_ref);
        $this->assertSame('pideaca:///comercio/'.$this->provider->id, $charge->return_path);
    }

    public function test_la_url_de_retorno_de_mercado_pago_lleva_el_origen(): void
    {
        FeeRule::create([
            'module' => 'mercado', 'country' => 'AR', 'currency' => 'ARS',
            'percent' => 1, 'fixed_fee' => 0, 'min_fee' => 0, 'active' => true,
        ]);

        [$client, $order] = $this->makeMarketOrder(10000);

        Http::fake([
            '*/checkout/preferences' => Http::response(['id' => 'PREF-ORIGIN', 'init_point' => 'https://mp/init'], 201),
        ]);

        $this->actingAs($client, 'sanctum')
            ->postJson('/api/mobile/v1/checkout/mercadopago/start', [
                'order_type' => 'order',
                'order_id' => $order->id,
                'screen' => PaymentOrigin::SCREEN_COMERCIO_DETAIL,
                'ref' => (string) $this->provider->id,
            ])
            ->assertOk();

        Http::assertSent(function ($request) {
            $back = $request->data()['back_urls']['success'] ?? '';

            return str_contains($back, 'app=movil')
                && str_contains($back, 'screen='.PaymentOrigin::SCREEN_COMERCIO_DETAIL)
                && str_contains($back, '/movil/pago');
        });
    }

    public function test_el_retorno_sigue_la_url_que_arma_mercado_pago(): void
    {
        $orden = $this->makeOrdenCotizada();

        Http::fake([
            '*/checkout/preferences' => Http::response(['id' => 'PREF-E2E', 'init_point' => 'https://mp/init'], 201),
        ]);

        $this->actingAs($this->customer)
            ->postJson('/api/v1/customer/service-orders/'.$orden->id.'/approve-onsite-estimate', [])
            ->assertStatus(409)
            ->assertJsonPath('code', 'DEPOSIT_PAYMENT_REQUIRED');

        // Se toma la URL de vuelta que quedo registrada en Mercado Pago.
        $backUrl = null;

        Http::assertSent(function ($request) use (&$backUrl) {
            $backUrl = $request->data()['back_urls']['success'] ?? null;

            return $backUrl !== null;
        });

        $this->assertNotNull($backUrl);

        // Esa URL es la que el navegador del cliente termina abriendo.
        $ruta = parse_url($backUrl, PHP_URL_PATH).'?'.parse_url($backUrl, PHP_URL_QUERY);

        $this->get($ruta)
            ->assertOk()
            ->assertSee('/?section=mis-servicios', false);
    }

    public function test_el_checkout_de_la_web_vuelve_a_la_web(): void
    {
        FeeRule::create([
            'module' => 'mercado', 'country' => 'AR', 'currency' => 'ARS',
            'percent' => 1, 'fixed_fee' => 0, 'min_fee' => 0, 'active' => true,
        ]);

        [$client, $order] = $this->makeMarketOrder(10000);

        Http::fake([
            '*/checkout/preferences' => Http::response(['id' => 'PREF-WEB', 'init_point' => 'https://mp/init'], 201),
        ]);

        $this->actingAs($client)
            ->postJson('/checkout/mercadopago/start', [
                'order_type' => 'order',
                'order_id' => $order->id,
                'screen' => PaymentOrigin::SCREEN_COMERCIOS,
            ])
            ->assertOk();

        $charge = Charge::where('order_type', 'order')->where('order_id', $order->id)->first();

        $this->assertNotNull($charge);
        $this->assertSame(PaymentOrigin::APP_WEB, $charge->origin_app);
        $this->assertSame(PaymentOrigin::SCREEN_COMERCIOS, $charge->origin_screen);
        $this->assertSame('/?section=comercios', $charge->return_path);

        Http::assertSent(function ($request) {
            $back = $request->data()['back_urls']['success'] ?? '';

            return str_contains($back, '/checkout/return')
                && str_contains($back, 'app=web')
                && str_contains($back, 'screen='.PaymentOrigin::SCREEN_COMERCIOS);
        });
    }

    public function test_el_pago_desde_una_tienda_vuelve_a_ese_comercio(): void
    {
        FeeRule::create([
            'module' => 'mercado', 'country' => 'AR', 'currency' => 'ARS',
            'percent' => 1, 'fixed_fee' => 0, 'min_fee' => 0, 'active' => true,
        ]);

        [$client, $order] = $this->makeMarketOrder(10000);

        Http::fake([
            '*/checkout/preferences' => Http::response(['id' => 'PREF-TIENDA', 'init_point' => 'https://mp/init'], 201),
        ]);

        $this->actingAs($client)
            ->postJson('/checkout/mercadopago/start', [
                'order_type' => 'order',
                'order_id' => $order->id,
                'screen' => PaymentOrigin::SCREEN_TIENDA,
                'ref' => (string) $this->provider->id,
            ])
            ->assertOk();

        $esperado = '/?section=comercios&shop='.$this->provider->id;

        $charge = Charge::where('order_type', 'order')->where('order_id', $order->id)->first();

        $this->assertNotNull($charge);
        $this->assertSame(PaymentOrigin::APP_WEB, $charge->origin_app);
        $this->assertSame(PaymentOrigin::SCREEN_TIENDA, $charge->origin_screen);
        $this->assertSame((string) $this->provider->id, $charge->origin_ref);
        $this->assertSame($esperado, $charge->return_path);

        Http::assertSent(function ($request) {
            $back = $request->data()['back_urls']['success'] ?? '';

            return str_contains($back, '/checkout/return')
                && str_contains($back, 'app=web')
                && str_contains($back, 'screen='.PaymentOrigin::SCREEN_TIENDA)
                && str_contains($back, 'ref='.$this->provider->id);
        });

        $this->get('/checkout/return?status=success&charge_id='.$charge->id)
            ->assertOk()
            // Blade escapa "&" en el HTML ("&amp;") y @json ("\u0026").
            ->assertSee('/?section=comercios&amp;shop='.$this->provider->id, false)
            ->assertSee('\u0026shop='.$this->provider->id, false);
    }

    public function test_el_origen_tienda_acepta_ref_numerico(): void
    {
        FeeRule::create([
            'module' => 'mercado', 'country' => 'AR', 'currency' => 'ARS',
            'percent' => 1, 'fixed_fee' => 0, 'min_fee' => 0, 'active' => true,
        ]);

        [, $order] = $this->makeMarketOrder(1000);

        Http::fake([
            '*/checkout/preferences' => Http::response(['id' => 'PREF-NUM', 'init_point' => 'https://mp/init'], 201),
            '*/v1/payments/search*' => Http::response(['results' => []], 200),
        ]);

        $response = $this->actingAs($this->customer)
            ->postJson('/checkout/mercadopago/start', [
                'order_type' => 'order',
                'order_id' => $order->id,
                'screen' => PaymentOrigin::SCREEN_TIENDA,
                'ref' => $this->provider->id, // numérico, como lo manda el panel
            ]);

        $response->assertOk()->assertJson(['success' => true, 'init_point' => 'https://mp/init']);

        $charge = Charge::where('order_type', 'order')->where('order_id', $order->id)->latest('id')->first();
        $this->assertNotNull($charge);
        $this->assertSame(PaymentOrigin::SCREEN_TIENDA, $charge->origin_screen);
        $this->assertSame((string) $this->provider->id, $charge->origin_ref);
        $this->assertSame('/?section=comercios&shop='.$this->provider->id, $charge->return_path);
    }

    public function test_el_origen_tienda_limpia_la_referencia_y_cae_al_listado_sin_id(): void
    {
        $origen = PaymentOrigin::resolve(PaymentOrigin::APP_WEB, PaymentOrigin::SCREEN_TIENDA, 'https://sitio-malicioso.com/?x=1');

        $this->assertStringStartsWith('/?section=comercios&shop=', $origen['return_path']);
        $this->assertStringNotContainsString('sitio-malicioso.com/', $origen['return_path']);
        $this->assertTrue(PaymentOrigin::isSafePath($origen['return_path']));

        $sinRef = PaymentOrigin::resolve(PaymentOrigin::APP_WEB, PaymentOrigin::SCREEN_TIENDA, null);

        $this->assertSame('/?section=comercios', $sinRef['return_path']);
    }

    public function test_el_retorno_muestra_el_estado_real_del_cobro(): void
    {
        $charge = $this->makeCharge(
            PaymentOrigin::web(PaymentOrigin::SCREEN_MIS_SERVICIOS, '42')
        );

        // El webhook todavia no llego: el cobro sigue pendiente.
        $this->get('/checkout/return?status=success&charge_id='.$charge->id)
            ->assertOk()
            ->assertSee('Pago en proceso', false)
            ->assertDontSee('Pago acreditado', false);

        $charge->update(['status' => Charge::STATUS_VERIFIED]);

        $this->get('/checkout/return?status=success&charge_id='.$charge->id)
            ->assertOk()
            ->assertSee('Pago acreditado', false);
    }

    public function test_el_retorno_web_vuelve_a_la_seccion_de_origen(): void
    {
        $charge = $this->makeCharge(
            PaymentOrigin::web(PaymentOrigin::SCREEN_MIS_SERVICIOS, '42')
        );

        $this->get('/checkout/return?status=success&charge_id='.$charge->id)
            ->assertOk()
            ->assertSee('/?section=mis-servicios', false);
    }

    public function test_el_retorno_movil_apunta_al_deep_link_de_la_app(): void
    {
        $charge = $this->makeCharge(
            PaymentOrigin::mobile(PaymentOrigin::SCREEN_REQUEST_DETAIL, '8')
        );

        $this->get('/movil/pago?status=success&charge_id='.$charge->id)
            ->assertOk()
            ->assertSee('pideaca:///request/8', false);
    }

    public function test_la_ruta_movil_pago_existe_y_no_da_error_404(): void
    {
        // Antes esta ruta no existia: el movil volvia de Mercado Pago a un 404.
        $this->get('/movil/pago?status=success')
            ->assertOk()
            ->assertSee('Pago acreditado', false);
    }

    public function test_el_retorno_web_cierra_la_pestana_de_pago_y_vuelve_a_la_original(): void
    {
        $response = $this->get('/checkout/return?status=success&app=web&screen='.PaymentOrigin::SCREEN_COMERCIOS)
            ->assertOk()
            ->assertSee('Pago acreditado', false);

        // Si hay una pestana original (window.opener), se cierra esta y se le
        // devuelve el foco; si no, hay redirect de fallback a la seccion origen.
        $response->assertSee('window.opener', false);
        $response->assertSee('self.close()', false);
        $response->assertSee('window.location.replace(destino)', false);
        $response->assertDontSee('pideaca:///', false);
    }

    public function test_el_retorno_movil_no_cierra_la_pestana_y_conserva_el_deep_link(): void
    {
        $charge = $this->makeCharge([
            'app' => PaymentOrigin::APP_MOBILE,
            'screen' => PaymentOrigin::SCREEN_REQUEST_DETAIL,
            'ref' => '8',
            'return_path' => 'pideaca:///request/8',
        ]);

        $response = $this->get('/movil/pago?status=success&charge_id='.$charge->id)
            ->assertOk()
            ->assertSee('pideaca:///request/8', false)
            ->assertSee('Abrir PideAca', false);

        // El cierre de pestana es solo para la web; el movil mantiene su
        // redireccion por deep link (deep link + auto-redirect a 1200 ms).
        $response->assertDontSee('origen.focus()', false);
        $response->assertDontSee('cerramos esta', false);
        $response->assertSee('window.location.replace(destino)', false);
    }

    public function test_una_pantalla_desconocida_cae_en_el_destino_generico(): void
    {
        $origen = PaymentOrigin::resolve(PaymentOrigin::APP_WEB, 'pantalla-inventada', '7');

        $this->assertNull($origen['screen']);
        $this->assertSame('/', $origen['return_path']);

        $origenMovil = PaymentOrigin::resolve(PaymentOrigin::APP_MOBILE, 'pantalla-inventada', '7');

        $this->assertSame('pideaca:///', $origenMovil['return_path']);
    }

    public function test_una_pantalla_movil_sin_referencia_cae_en_el_destino_generico(): void
    {
        $origen = PaymentOrigin::resolve(PaymentOrigin::APP_MOBILE, PaymentOrigin::SCREEN_REQUEST_DETAIL, null);

        $this->assertNull($origen['screen']);
        $this->assertSame('pideaca:///', $origen['return_path']);
    }

    public function test_el_cliente_no_puede_inyectar_un_destino_externo(): void
    {
        $origen = PaymentOrigin::resolve(PaymentOrigin::APP_WEB, 'mis-servicios', 'https://sitio-malicioso.com');

        // La referencia se limpia: solo quedan caracteres seguros y el destino
        // sigue siendo una ruta propia.
        $this->assertStringStartsWith('/?section=mis-servicios', $origen['return_path']);
        $this->assertStringNotContainsString('sitio-malicioso.com/', $origen['return_path']);
        $this->assertFalse(PaymentOrigin::isSafePath('https://sitio-malicious.com'));
        $this->assertFalse(PaymentOrigin::isSafePath('//sitio-malicious.com'));
        $this->assertTrue(PaymentOrigin::isSafePath('/?section=mis-servicios'));
        $this->assertTrue(PaymentOrigin::isSafePath('pideaca:///request/8'));
    }

    public function test_el_retorno_descarta_un_destino_inseguro_guardado(): void
    {
        $charge = $this->makeCharge([
            'app' => PaymentOrigin::APP_WEB,
            'screen' => PaymentOrigin::SCREEN_MIS_SERVICIOS,
            'ref' => '1',
            'return_path' => 'https://sitio-malicioso.com',
        ]);

        $this->get('/checkout/return?status=success&charge_id='.$charge->id)
            ->assertOk()
            ->assertDontSee('sitio-malicioso.com', false);
    }

    public function test_el_retorno_sin_cobro_no_rompe(): void
    {
        $this->get('/checkout/return?status=success')
            ->assertOk()
            ->assertSee('Pago acreditado', false);
    }

    public function test_la_sena_web_registra_el_origen_en_la_url_de_retorno(): void
    {
        $orden = $this->makeOrdenCotizada();

        Http::fake([
            '*/checkout/preferences' => Http::response(['id' => 'PREF-SENA', 'init_point' => 'https://mp/init'], 201),
        ]);

        $this->actingAs($this->customer)
            ->postJson('/api/v1/customer/service-orders/'.$orden->id.'/approve-onsite-estimate', [])
            ->assertStatus(409)
            ->assertJsonPath('code', 'DEPOSIT_PAYMENT_REQUIRED');

        $charge = Charge::where('order_type', 'service_order')->where('order_id', $orden->id)->first();

        $this->assertNotNull($charge);
        $this->assertSame(PaymentOrigin::APP_WEB, $charge->origin_app);
        $this->assertSame(PaymentOrigin::SCREEN_MIS_SERVICIOS, $charge->origin_screen);
        $this->assertSame((string) $orden->id, $charge->origin_ref);
        $this->assertSame('/?section=mis-servicios&order='.$orden->id, $charge->return_path);

        Http::assertSent(function ($request) {
            $back = $request->data()['back_urls']['success'] ?? '';

            return str_contains($back, 'app=web')
                && str_contains($back, 'screen='.PaymentOrigin::SCREEN_MIS_SERVICIOS);
        });
    }

    public function test_la_sena_movil_registra_el_origen_y_vuelve_por_movil_pago(): void
    {
        $orden = $this->makeOrdenCotizada();

        Http::fake([
            '*/checkout/preferences' => Http::response(['id' => 'PREF-SENA', 'init_point' => 'https://mp/init'], 201),
        ]);

        $this->actingAs($this->customer, 'sanctum')
            ->postJson('/api/mobile/v1/service-orders/'.$orden->id.'/approve-estimate', [])
            ->assertStatus(409)
            ->assertJsonPath('code', 'DEPOSIT_PAYMENT_REQUIRED');

        $charge = Charge::where('order_type', 'service_order')->where('order_id', $orden->id)->first();

        $this->assertNotNull($charge);
        $this->assertSame(PaymentOrigin::APP_MOBILE, $charge->origin_app);
        $this->assertSame(PaymentOrigin::SCREEN_REQUEST_DETAIL, $charge->origin_screen);
        $this->assertSame('pideaca:///request/'.$orden->id, $charge->return_path);

        Http::assertSent(function ($request) {
            $back = $request->data()['back_urls']['success'] ?? '';

            return str_contains($back, '/movil/pago')
                && str_contains($back, 'app=movil')
                && str_contains($back, 'screen='.PaymentOrigin::SCREEN_REQUEST_DETAIL);
        });
    }

    // ------------------------------------------------------------- helpers

    /**
     * @param  array{app: string, screen: string|null, ref: string|null, return_path: string}  $origin
     */
    private function makeCharge(array $origin): Charge
    {
        return Charge::create([
            'module' => 'hogar',
            'order_type' => 'service_order',
            'order_id' => 1,
            'amount' => 1000,
            'currency' => 'ARS',
            'method' => Charge::METHOD_MERCADOPAGO,
            'status' => Charge::STATUS_PENDING,
            'origin_app' => $origin['app'],
            'origin_screen' => $origin['screen'],
            'origin_ref' => $origin['ref'],
            'return_path' => $origin['return_path'],
        ]);
    }

    private function makeOrdenCotizada(): ServiceOrder
    {
        return ServiceOrder::create([
            'customer_id' => $this->customer->id,
            'merchant_id' => $this->provider->id,
            'sub_group_id' => $this->subgroup->id,
            'order_type' => ServiceOrder::TYPE_EMERGENCY,
            'status' => ServiceOrder::STATUS_QUOTED,
            'visit_fee' => 0,
            'additional_cost' => 1500,
            'total_amount' => 1500,
            'escrow_status' => ServiceOrder::ESCROW_HOLDING,
        ]);
    }

    /**
     * @return array{User, Order}
     */
    private function makeMarketOrder(float $total): array
    {
        $country = Country::firstOrCreate(['name' => 'Argentina'], ['iso_code' => 'AR']);

        $address = Address::create([
            'user_id' => $this->customer->id,
            'country_id' => $country->id,
            'street' => 'Calle',
            'number' => '1',
            'is_primary' => true,
        ]);

        $order = Order::create([
            'provider_id' => $this->provider->id,
            'user_id' => $this->customer->id,
            'address_id' => $address->id,
            'order_number' => 'PIDE-'.uniqid(),
            'status' => 'pending',
            'subtotal' => $total,
            'delivery_fee' => 0,
            'discount' => 0,
            'total' => $total,
            'payment_method' => 'mercadopago',
        ]);

        return [$this->customer, $order];
    }
}
