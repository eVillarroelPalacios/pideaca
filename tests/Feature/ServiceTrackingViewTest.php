<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\Module;
use App\Models\Page;
use App\Models\Provider;
use App\Models\ServiceOrder;
use App\Models\SubGroup;
use App\Models\TypeUser;
use App\Models\User;
use App\Models\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Seguimiento en vivo de la urgencia (web).
 *
 * Cuando el profesional manda el presupuesto, la ventana del cliente tiene
 * que actualizarse sola y mostrar el monto con el boton de pagar la sena: antes
 * la orden en QUOTED caia en la misma etapa que "recien enviada" y el cliente
 * se quedaba mirando el shimmer sin ver el presupuesto.
 */
class ServiceTrackingViewTest extends TestCase
{
    use RefreshDatabase;

    private User $providerUser;

    private Provider $provider;

    private User $customer;

    private SubGroup $subgroup;

    protected function setUp(): void
    {
        parent::setUp();

        $prestador = TypeUser::firstOrCreate(['description' => 'Prestador']);
        $cliente = TypeUser::firstOrCreate(['description' => 'Cliente']);
        UserStatus::firstOrCreate(['status' => 'Activo']);

        $moduleB = Module::firstOrCreate(
            ['description' => 'Servicios del Hogar & Bienestar'],
            ['icon' => null]
        );

        $pagina = Page::firstOrCreate(
            ['description' => 'Solicitar Servicio'],
            ['url' => 'solicitar-servicio', 'module_id' => $moduleB->id]
        );

        $this->providerUser = User::create([
            'name' => 'Gasista Track',
            'email' => 'track-prestador@example.com',
            'type_user_id' => $prestador->id,
            'password' => 'password',
        ]);

        $this->provider = Provider::create([
            'user_id' => $this->providerUser->id,
            'business_name' => 'Gasista Track',
            'is_active' => true,
            'zone' => 'Caballito',
        ]);

        $this->customer = User::create([
            'name' => 'Cliente Track',
            'email' => 'track-cliente@example.com',
            'type_user_id' => $cliente->id,
            'password' => 'password',
        ]);
        $this->customer->pages()->attach($pagina->id);

        $group = Group::firstOrCreate(['description' => 'Servicios del Hogar & Bienestar']);
        config(['catalog.service_group_id' => $group->id]);

        $this->subgroup = SubGroup::firstOrCreate(
            ['description' => 'Gasistas Track', 'group_id' => $group->id]
        );

        $this->provider->subgroups()->attach($this->subgroup->id);
    }

    public function test_el_seguimiento_tiene_una_etapa_para_el_presupuesto(): void
    {
        $html = $this->actingAs($this->customer)->get('/')->assertStatus(200)->getContent();

        // QUOTED es su propia etapa: no cae en "contactando al prestador".
        $this->assertStringContainsString("case 'QUOTED': return 'quoted';", $html);
        $this->assertStringContainsString("if (stage === 'quoted') return 1;", $html);
        $this->assertStringContainsString('quoted: [\'Presupuestado\'', $html);
        $this->assertStringContainsString('El prestador te envió un presupuesto', $html);
    }

    public function test_el_seguimiento_muestra_el_presupuesto_con_el_boton_de_pagar_la_sena(): void
    {
        $html = $this->actingAs($this->customer)->get('/')->assertStatus(200)->getContent();

        // La card con el monto, el detalle y el boton de aprobar.
        $this->assertStringContainsString('function fdSolicTrackQuoteCard(order, buttonId)', $html);
        $this->assertStringContainsString('Presupuesto del profesional', $html);
        $this->assertStringContainsString('Aprobar y pagar la seña', $html);
        $this->assertStringContainsString('Seña a pagar', $html);

        // El boton aprueba el presupuesto y dispara el checkout de MP.
        $this->assertStringContainsString('window.fdSolicTrackApprove = function (orderId, buttonId)', $html);
        $this->assertStringContainsString('/approve-onsite-estimate', $html);
        $this->assertStringContainsString("json.code === 'DEPOSIT_PAYMENT_REQUIRED' && json.init_point", $html);
    }

    public function test_el_seguimiento_no_muestra_boton_de_llamar_ni_de_whatsapp(): void
    {
        $html = $this->actingAs($this->customer)->get('/')->assertStatus(200)->getContent();

        // En la card del prestador no hay contacto directo: el chat de la
        // plataforma y los avisos de la app.
        $card = $this->extractFunction($html, 'fdSolicTrackProviderCard');

        $this->assertNotSame('', $card);
        $this->assertStringNotContainsString('Llamar', $card);
        $this->assertStringNotContainsString('WhatsApp', $card);
        $this->assertStringNotContainsString('wa.me/', $card);
        $this->assertStringNotContainsString('tel:', $card);

        // Y tampoco queda el estilo que se usaba para esos botones.
        $this->assertStringNotContainsString('fd-contact', $html);
    }

    public function test_la_confirmacion_de_la_cita_se_refresca_sola(): void
    {
        $html = $this->actingAs($this->customer)->get('/')->assertStatus(200)->getContent();

        // El polling de la confirmacion de la cita.
        $this->assertStringContainsString('function fdSolicSchedPoll()', $html);
        $this->assertStringContainsString('function fdSolicSchedRefresh()', $html);

        // Y se arranca al mostrar la confirmacion.
        $start = $this->extractFunction($html, 'fdSolicSchedConfirmStart');
        $this->assertStringContainsString('fdSolicSchedPoll();', $start);

        // Consulta el mismo endpoint que usa el seguimiento de la urgencia.
        $refresh = $this->extractFunction($html, 'fdSolicSchedRefresh');
        $this->assertStringContainsString('FD_SOLIC_URLS.tracking', $refresh);
    }

    public function test_la_confirmacion_de_la_cita_muestra_el_presupuesto_para_pagar_la_sena(): void
    {
        $html = $this->actingAs($this->customer)->get('/')->assertStatus(200)->getContent();

        $render = $this->extractFunction($html, 'fdSolicSchedConfirmRender');

        // Cuando el prestador manda el presupuesto, la pantalla muestra la
        // card con el monto y el boton de pagar la sena (la misma que usa el
        // seguimiento de la urgencia).
        $this->assertStringContainsString("fdSolicTrackQuoteCard(order, 'fd-solic-sched-approve')", $render);
        $this->assertStringContainsString('El prestador envió su presupuesto', $render);
        $this->assertStringContainsString('Cita confirmada', $render);
        $this->assertStringContainsString('Pendiente de confirmación por el prestador', $render);

        // El aviso se arma con el helper.
        $this->assertStringContainsString('function fdSolicSchedNotice(', $html);
    }

    public function test_el_polling_de_la_cita_se_detiene_al_salir_de_la_pantalla(): void
    {
        $html = $this->actingAs($this->customer)->get('/')->assertStatus(200)->getContent();

        foreach (['fdSolicSchedConfirmServices', 'fdSolicSchedConfirmAgain'] as $fn) {
            $code = $this->extractFunction($html, $fn);

            $this->assertNotSame('', $code);
            $this->assertStringContainsString('fdSolicSchedPollStop();', $code);
        }

        // Y tambien al volver al catalogo de prestadores.
        $back = $this->extractFunction($html, 'fdSolicBack');
        $this->assertStringContainsString('fdSolicSchedPollStop();', $back);
    }

    /**
     * Devuelve el codigo de una funcion del script de la vista para poder
     * verificar su contenido sin arrastrar el resto de la pagina.
     *
     * Sirve tanto para `function fdAlgo(...)` como para
     * `window.fdAlgo = function (...)`.
     */
    private function extractFunction(string $html, string $name): string
    {
        $start = strpos($html, 'function '.$name.'(');

        if ($start === false) {
            $start = strpos($html, $name.' = function (');

            if ($start === false) {
                return '';
            }
        }

        // La funcion termina donde empieza la siguiente del mismo nivel.
        $end = false;
        foreach (["\n    function ", "\n    window."] as $marker) {
            $pos = strpos($html, $marker, $start + 10);

            if ($pos !== false && ($end === false || $pos < $end)) {
                $end = $pos;
            }
        }

        return $end === false
            ? substr($html, $start)
            : substr($html, $start, $end - $start);
    }

    public function test_el_seguimiento_refresca_mas_rapido_cuando_hay_presupuesto(): void
    {
        $html = $this->actingAs($this->customer)->get('/')->assertStatus(200)->getContent();

        // Con el presupuesto en mano el cliente lo ve rapido.
        $this->assertStringContainsString(
            "fdSolicTrackStage === 'quoted' ? 5000",
            $html
        );
    }

    public function test_la_orden_presupuestada_llega_con_el_monto_y_el_detalle(): void
    {
        $orden = ServiceOrder::create([
            'customer_id' => $this->customer->id,
            'merchant_id' => $this->provider->id,
            'sub_group_id' => $this->subgroup->id,
            'order_type' => ServiceOrder::TYPE_EMERGENCY,
            'status' => ServiceOrder::STATUS_QUOTED,
            'visit_fee' => 0,
            'additional_cost' => 300,
            'total_amount' => 300,
            'estimate_details' => 'Yo reparo eso en 40 minutos',
            'escrow_status' => ServiceOrder::ESCROW_HOLDING,
        ]);

        $payload = $this->actingAs($this->customer)
            ->getJson('/api/v1/customer/service-orders/'.$orden->id)
            ->assertOk()
            ->json('data.order');

        $this->assertSame('QUOTED', $payload['status']);
        $this->assertSame(300.0, (float) $payload['additional_cost']);
        $this->assertSame('Yo reparo eso en 40 minutos', $payload['estimate_details']);
        $this->assertSame(10.0, (float) $payload['deposit_percent']);
    }
}
