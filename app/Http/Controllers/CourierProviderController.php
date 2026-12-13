<?php

namespace App\Http\Controllers;

use App\Models\CourierProvider;
use App\Models\CourierProviderLocationSetting;
use App\Models\Location;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;
use Throwable;
use Inertia\Inertia;
use Inertia\Response;

class CourierProviderController extends Controller
{
    private const ZONES = ['inside_dhaka','outside_dhaka','remote_special'];
    private const CODES = ['steadfast','carrybee','bangladesh_post','pathao','redx'];

    public function page(Request $request): Response
    {
        abort_unless($request->user()->can('system.shipping.view'), 403);
        return Inertia::render('Shipping/CourierProviders', [
            'canManage' => $request->user()->can('system.shipping.update'),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('system.shipping.view'), 403);
        $providers = CourierProvider::query()->with(['rates'=>fn($q)=>$q->orderBy('sort_order')->orderBy('id'), 'locationSettings.location'])->orderBy('priority')->orderBy('name')->get();
        return response()->json(['data'=>$providers->map(fn($provider) => $this->providerPayload($provider)),'zones'=>self::ZONES,'available_locations'=>Location::query()->active()->orderBy('name')->get(['id','name','code'])]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('system.shipping.update'), 403);
        $data=$request->validate([
            'code'=>['required',Rule::in(self::CODES),'unique:courier_providers,code'],'name'=>['required','string','max:120'],
            'description'=>['nullable','string','max:2000'],'logo_url'=>['nullable','url','max:2048'],'is_enabled'=>['boolean'],
            'priority'=>['required','integer','min:1','max:65535'],'environment'=>['required',Rule::in(['sandbox','production'])],
            'capabilities'=>['array'],'capabilities.*'=>['string',Rule::in(['quote','booking','tracking','cod','webhook'])],
            'service_zones'=>['array'],'service_zones.*'=>[Rule::in(self::ZONES)],'credentials'=>['nullable','array'],'credentials.api_key'=>['nullable','string','max:255'],'credentials.secret_key'=>['nullable','string','max:255'],'credentials.webhook_token'=>['nullable','string','max:255'],'credentials.base_url'=>['nullable','url','starts_with:https://','max:2048'],
            'settings'=>['nullable','array'],'settings.base_url'=>['nullable','url','starts_with:https://','max:2048'],'rates'=>['array'],'rates.*.zone_code'=>['required',Rule::in(self::ZONES)],
            'rates.*.min_weight_grams'=>['required','integer','min:0'],'rates.*.max_weight_grams'=>['nullable','integer','gt:rates.*.min_weight_grams'],
            'rates.*.base_charge'=>['required','numeric','min:0'],'rates.*.additional_per_kg'=>['nullable','numeric','min:0'],
            'rates.*.cod_charge_percent'=>['nullable','numeric','min:0','max:100'],'rates.*.is_enabled'=>['boolean'],
        ]);
        $provider=DB::transaction(function() use($data){
            $provider=CourierProvider::create(collect($data)->except('rates')->all());
            foreach($data['rates']??[] as $rate) $provider->rates()->create($rate);
            DB::table('courier_provider_audits')->insert(['courier_provider_id'=>$provider->id,'actor_id'=>auth()->id(),'action'=>'created','changes'=>json_encode(['code'=>$provider->code,'is_enabled'=>$provider->is_enabled,'priority'=>$provider->priority]),'created_at'=>now()]);
            return $provider->load(['rates', 'locationSettings.location']);
        });
        return response()->json(['message'=>'Courier provider created.','data'=>$this->providerPayload($provider)],201);
    }

    public function update(Request $request, CourierProvider $provider): JsonResponse
    {
        abort_unless($request->user()->can('system.shipping.update'), 403);
        $data=$request->validate([
            'name'=>['sometimes','required','string','max:120'],'description'=>['nullable','string','max:2000'],
            'logo_url'=>['nullable','url','max:2048'],'is_enabled'=>['sometimes','boolean'],'priority'=>['sometimes','integer','min:1','max:65535'],
            'environment'=>['sometimes',Rule::in(['sandbox','production'])],'capabilities'=>['sometimes','array'],
            'capabilities.*'=>['string',Rule::in(['quote','booking','tracking','cod','webhook'])],'service_zones'=>['sometimes','array'],
            'service_zones.*'=>[Rule::in(self::ZONES)],'credentials'=>['sometimes','nullable','array'],'credentials.api_key'=>['nullable','string','max:255'],'credentials.secret_key'=>['nullable','string','max:255'],'credentials.webhook_token'=>['nullable','string','max:255'],'credentials.base_url'=>['nullable','url','starts_with:https://','max:2048'],'settings'=>['sometimes','nullable','array'],'settings.base_url'=>['nullable','url','starts_with:https://','max:2048'],
            'rates'=>['sometimes','array'],'rates.*.zone_code'=>['required',Rule::in(self::ZONES)],'rates.*.min_weight_grams'=>['required','integer','min:0'],
            'rates.*.max_weight_grams'=>['nullable','integer','gt:rates.*.min_weight_grams'],'rates.*.base_charge'=>['required','numeric','min:0'],
            'rates.*.additional_per_kg'=>['nullable','numeric','min:0'],'rates.*.cod_charge_percent'=>['nullable','numeric','min:0','max:100'],'rates.*.is_enabled'=>['boolean'],
        ]);
        DB::transaction(function() use($provider,$data){
            $rates=$data['rates']??null; unset($data['rates']);
            if (array_key_exists('credentials', $data)) {
                $existingCredentials = is_array($provider->credentials) ? $provider->credentials : [];
                $incomingCredentials = is_array($data['credentials']) ? $data['credentials'] : [];
                $incomingCredentials = array_filter($incomingCredentials, static fn ($value): bool => $value !== null && $value !== '');
                $data['credentials'] = array_merge($existingCredentials, $incomingCredentials);
                if ($data['credentials'] === []) unset($data['credentials']);
            }
            if (array_key_exists('settings', $data) && is_array($data['settings'])) {
                $data['settings'] = array_merge(is_array($provider->settings) ? $provider->settings : [], $data['settings']);
            }
            $provider->update($data);
            if($rates!==null){$provider->rates()->delete(); foreach($rates as $rate)$provider->rates()->create($rate);}
            DB::table('courier_provider_audits')->insert(['courier_provider_id'=>$provider->id,'actor_id'=>auth()->id(),'action'=>'updated','changes'=>json_encode(array_merge(collect($data)->except(['credentials'])->all(), ['credentials_updated' => array_key_exists('credentials', $data)])),'created_at'=>now()]);
        });
        return response()->json(['message'=>'Courier provider updated.','data'=>$this->providerPayload($provider->fresh()->load(['rates', 'locationSettings.location']))]);
    }


    public function testConnection(Request $request, CourierProvider $provider): JsonResponse
    {
        abort_unless($request->user()->can('system.shipping.update'), 403);
        abort_unless($provider->code === 'steadfast', 422, 'Connection testing is currently available for Steadfast only.');

        $credentials = is_array($provider->credentials) ? $provider->credentials : [];
        $apiKey = trim((string) ($credentials['api_key'] ?? ''));
        $secretKey = trim((string) ($credentials['secret_key'] ?? ''));
        if ($apiKey === '' || $secretKey === '') {
            return response()->json(['message' => 'Save both Steadfast API Key and Secret Key before testing the connection.'], 422);
        }

        $settings = is_array($provider->settings) ? $provider->settings : [];
        $configuredBaseUrl = $credentials['base_url'] ?? $settings['base_url'] ?? null;
        if ($provider->environment === 'sandbox' && blank($configuredBaseUrl)) {
            return response()->json([
                'message' => 'No generally available Steadfast sandbox host is configured. Ask Steadfast for an approved sandbox base URL and save it explicitly; the production portal will not be used as a sandbox.',
            ], 422);
        }
        $baseUrl = rtrim((string) ($configuredBaseUrl ?: config('order_integrations.couriers.steadfast.base_url', 'https://portal.packzy.com/api/v1')), '/');
        $host = strtolower((string) parse_url($baseUrl, PHP_URL_HOST));
        $trustedHost = $host === 'portal.packzy.com'
            || str_ends_with($host, '.packzy.com')
            || $host === 'steadfast.com.bd'
            || str_ends_with($host, '.steadfast.com.bd');
        if (! str_starts_with($baseUrl, 'https://') || ! $trustedHost) {
            return response()->json(['message' => 'The Steadfast API base URL must use HTTPS and a Steadfast-owned domain.'], 422);
        }

        try {
            $response = Http::connectTimeout(5)->timeout(15)->withoutRedirecting()
                ->acceptJson()
                ->withHeaders(['Api-Key' => $apiKey, 'Secret-Key' => $secretKey])
                ->get($baseUrl.'/get_balance');

            if (! $response->successful()) {
                throw new \RuntimeException('Steadfast returned HTTP '.$response->status().'.');
            }

            $payload = $response->json() ?? [];
            $balance = data_get($payload, 'current_balance');
            if (! is_numeric($balance) || data_get($payload, 'status') === 'error') {
                throw new \RuntimeException('Steadfast did not return a valid account balance response.');
            }

            $provider->forceFill([
                'health_status' => 'connected',
                'last_health_check_at' => now(),
            ])->save();

            DB::table('courier_provider_audits')->insert([
                'courier_provider_id' => $provider->id,
                'actor_id' => $request->user()->id,
                'action' => 'connection_test_succeeded',
                'changes' => json_encode(['environment' => $provider->environment], JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);

            return response()->json([
                'message' => 'Steadfast connection verified.',
                'data' => [
                    'health_status' => 'connected',
                    'current_balance' => number_format((float) $balance, 2, '.', ''),
                    'checked_at' => now()->toIso8601String(),
                ],
            ]);
        } catch (Throwable $exception) {
            report($exception);
            $provider->forceFill([
                'health_status' => 'unreachable',
                'last_health_check_at' => now(),
            ])->save();

            DB::table('courier_provider_audits')->insert([
                'courier_provider_id' => $provider->id,
                'actor_id' => $request->user()->id,
                'action' => 'connection_test_failed',
                'changes' => json_encode(['environment' => $provider->environment], JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);

            return response()->json([
                'message' => 'Could not verify the Steadfast connection. Check the saved credentials and base URL, then try again.',
                'data' => ['health_status' => 'unreachable', 'checked_at' => now()->toIso8601String()],
            ], 422);
        }
    }

    public function updateLocationSettings(Request $request, CourierProvider $provider, Location $location): JsonResponse
    {
        abort_unless($request->user()->can('system.shipping.update'), 403);
        abort_unless($location->is_active, 422, 'Courier settings can only be assigned to an active location.');
        $data = $request->validate([
            'is_enabled' => ['required','boolean'],
            'service_zones' => ['nullable','array'],
            'service_zones.*' => [Rule::in(self::ZONES)],
            'pickup_address' => ['nullable','string','max:500'],
            'pickup_phone' => ['nullable','string','max:40'],
        ]);
        $setting = CourierProviderLocationSetting::query()->updateOrCreate(
            ['courier_provider_id' => $provider->id, 'location_id' => $location->id],
            [
                'is_enabled' => $data['is_enabled'],
                'service_zones' => $data['service_zones'] ?? [],
                'pickup_address' => $data['pickup_address'] ?? null,
                'pickup_phone' => $data['pickup_phone'] ?? null,
            ],
        );
        DB::table('courier_provider_audits')->insert([
            'courier_provider_id' => $provider->id, 'actor_id' => $request->user()->id,
            'action' => 'location_settings_updated',
            'changes' => json_encode(['location_id' => $location->id, 'is_enabled' => $setting->is_enabled, 'service_zones' => $setting->service_zones], JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
        return response()->json(['message' => 'Courier availability saved for '.$location->name.'.', 'data' => [
            'id' => $setting->id, 'location_id' => $location->id, 'location_name' => $location->name,
            'is_enabled' => $setting->is_enabled, 'service_zones' => $setting->service_zones,
            'pickup_address' => $setting->pickup_address, 'pickup_phone' => $setting->pickup_phone,
        ]]);
    }

    public function resetLocationSettings(Request $request, CourierProvider $provider, Location $location): JsonResponse
    {
        abort_unless($request->user()->can('system.shipping.update'), 403);
        $deleted = CourierProviderLocationSetting::query()->where('courier_provider_id', $provider->id)->where('location_id', $location->id)->delete();
        DB::table('courier_provider_audits')->insert([
            'courier_provider_id' => $provider->id, 'actor_id' => $request->user()->id,
            'action' => 'location_settings_reset',
            'changes' => json_encode(['location_id' => $location->id, 'deleted' => (bool) $deleted], JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
        return response()->json(['message' => 'Location override removed; global courier settings now apply.']);
    }

    /** Never serialize encrypted provider credentials back to the browser. */
    private function providerPayload(CourierProvider $provider): array
    {
        $credentials = is_array($provider->credentials) ? $provider->credentials : [];
        $hasCredentials = $provider->code === 'steadfast'
            ? filled($credentials['api_key'] ?? null) && filled($credentials['secret_key'] ?? null)
            : $credentials !== [];
        return [
            'id' => $provider->id, 'code' => $provider->code, 'name' => $provider->name,
            'description' => $provider->description, 'logo_url' => $provider->logo_url,
            'is_enabled' => $provider->is_enabled, 'priority' => $provider->priority,
            'environment' => $provider->environment, 'capabilities' => $provider->capabilities ?? [],
            'service_zones' => $provider->service_zones ?? self::ZONES,
            'has_credentials' => $hasCredentials,
            'has_webhook_token' => filled($credentials['webhook_token'] ?? null),
            'has_base_url' => filled($credentials['base_url'] ?? data_get($provider->settings, 'base_url')),
            'health_status' => $provider->health_status,
            'last_health_check_at' => $provider->last_health_check_at,
            'rates' => $provider->rates,
            'location_settings' => $provider->locationSettings->map(fn ($setting) => [
                'id' => $setting->id, 'location_id' => $setting->location_id,
                'location_name' => $setting->location?->name, 'is_enabled' => $setting->is_enabled,
                'service_zones' => $setting->service_zones ?? [], 'pickup_address' => $setting->pickup_address,
                'pickup_phone' => $setting->pickup_phone,
            ])->values(),
        ];
    }

    public function destroy(Request $request, CourierProvider $provider): JsonResponse
    {
        abort_unless($request->user()->can('system.shipping.update'), 403);
        abort_if($provider->rates()->exists(), 422, 'Remove its rate rules before deleting this provider.');
        DB::table('courier_provider_audits')->insert(['courier_provider_id'=>$provider->id,'actor_id'=>$request->user()->id,'action'=>'deleted','changes'=>json_encode(['code'=>$provider->code,'name'=>$provider->name]),'created_at'=>now()]);
        $provider->delete(); return response()->json(['message'=>'Courier provider deleted.']);
    }
}
