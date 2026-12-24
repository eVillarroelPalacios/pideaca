<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\Country;
use App\Models\Module;
use App\Models\Page;
use App\Models\Region;
use App\Models\TypeUser;
use App\Models\User;
use App\Models\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Datos de acceso de la cita programada.
 *
 * El cliente no tiene que volver a escribir su direccion en cada cita: los
 * datos de acceso se precargan con la direccion principal de su perfil. Antes
 * el formulario de cita programaba salia vacio (solo se precargaba el input
 * de texto de la urgencia).
 */
class ServiceScheduledAddressPrefillTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    private Country $country;

    private Region $province;

    protected function setUp(): void
    {
        parent::setUp();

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

        $this->customer = User::create([
            'name' => 'Cliente Direccion',
            'email' => 'direccion-cliente@example.com',
            'type_user_id' => $cliente->id,
            'password' => 'password',
        ]);
        $this->customer->pages()->attach($pagina->id);

        $this->country = Country::firstOrCreate(
            ['iso_code' => 'AR'],
            ['name' => 'Argentina', 'is_active' => true]
        );

        $this->province = Region::create([
            'country_id' => $this->country->id,
            'name' => 'Buenos Aires',
            'type' => 'province',
        ]);
    }

    public function test_la_cita_programada_precarga_la_direccion_del_perfil(): void
    {
        $html = $this->actingAs($this->customer)->get('/')->assertStatus(200)->getContent();

        // La funcion que trae los datos de acceso del perfil.
        $this->assertStringContainsString('function fdSolicPrefillScheduledAddress()', $html);
        $this->assertStringContainsString('fdProfileAddressLoad()', $html);

        // Y se llama cuando el cliente elige pedir una cita programada.
        $pick = $this->extractFunction($html, 'fdSolicPick');
        $this->assertStringContainsString('fdSolicPrefillScheduledAddress();', $pick);

        // El aviso para que el cliente sepa de donde salio la direccion.
        $this->assertStringContainsString('id="fd-solic-address-hint"', $html);
        $this->assertStringContainsString('Rellenamos con la dirección de tu perfil', $html);
    }

    public function test_la_precarga_no_pisa_lo_que_ya_escribio_el_cliente(): void
    {
        $html = $this->actingAs($this->customer)->get('/')->assertStatus(200)->getContent();

        $prefill = $this->extractFunction($html, 'fdSolicPrefillScheduledAddress');

        // Calle y numero, piso/depto, barrio/zona y notas.
        $this->assertStringContainsString('fd-solic-address-street', $prefill);
        $this->assertStringContainsString('fd-solic-address-unit', $prefill);
        $this->assertStringContainsString('fd-solic-address-neighborhood', $prefill);
        $this->assertStringContainsString('fd-solic-notes', $prefill);

        // El control de "solo si esta vacio" vive en el helper.
        $helper = $this->extractFunction($html, 'fdSolicFillIfEmpty');
        $this->assertStringContainsString('input.value.trim()', $helper);
    }

    public function test_el_perfil_de_la_web_entrega_los_datos_que_precargan_la_cita(): void
    {
        $this->saveAddress();

        $address = $this->actingAs($this->customer)
            ->getJson('/profile/address')
            ->assertOk()
            ->json('address');

        $this->assertSame('Av. Rivadavia', $address['street']);
        $this->assertSame('1234', $address['number']);
        $this->assertSame('4B', $address['floor_apartment']);
        $this->assertSame('Frente a la plaza', $address['notes']);
        $this->assertSame('Buenos Aires', $address['province']['name']);
    }

    public function test_el_perfil_de_la_api_movil_entrega_los_datos_que_precargan_la_cita(): void
    {
        $this->saveAddress();

        $address = $this->actingAs($this->customer, 'sanctum')
            ->getJson('/api/mobile/v1/profile/address')
            ->assertOk()
            ->json('address');

        $this->assertSame('Av. Rivadavia', $address['street']);
        $this->assertSame('1234', $address['number']);
        $this->assertSame('4B', $address['floor_apartment']);
        $this->assertSame('Frente a la plaza', $address['notes']);
        $this->assertSame('Buenos Aires', $address['province']['name']);
    }

    /**
     * Guarda la direccion principal del cliente (la que usa el perfil).
     */
    private function saveAddress(): void
    {
        Address::create([
            'user_id' => $this->customer->id,
            'country_id' => $this->country->id,
            'province_id' => $this->province->id,
            'street' => 'Av. Rivadavia',
            'number' => '1234',
            'floor_apartment' => '4B',
            'postal_code' => 'B1602',
            'notes' => 'Frente a la plaza',
            'is_primary' => true,
            'sort_order' => 0,
        ]);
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
}
