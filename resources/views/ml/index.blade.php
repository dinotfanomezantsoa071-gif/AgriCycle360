<x-app-layout>
    <x-slot name="header">
        <div class="ac-page-title">
            <h1>Dinot Machine</h1>
            <p>Prédictions, synchronisation des données et administration des modèles</p>
        </div>
    </x-slot>

    <div class="ac-dash">
        <div class="ac-stack">
            @if (session('success'))
                <div class="ac-alert ac-alert--success">{{ session('success') }}</div>
            @endif
            @if (session('error'))
                <div class="ac-alert ac-alert--danger">{{ session('error') }}</div>
            @endif

            @if (session('ml_result'))
                @php $mlResult = session('ml_result'); @endphp
                <section class="ac-card ac-card-pad ac-rise" style="--i:0">
                    <div class="ac-card-head">
                        <div><h3 class="ac-card-title">Dernière prédiction</h3><p class="ac-card-sub">Résultat fourni par le service Django</p></div>
                        <span class="ac-badge tone-info">{{ $mlResult['model'] ?? 'Modèle' }} · v{{ $mlResult['version'] ?? '?' }}</span>
                    </div>
                    <strong style="font-size:1.8rem">{{ is_array($mlResult['prediction'] ?? null) ? json_encode($mlResult['prediction']) : ($mlResult['prediction'] ?? '—') }}</strong>
                    @if (!empty($mlResult['probabilities']))
                        <p class="ac-card-sub">Probabilités : {{ collect($mlResult['probabilities'])->map(fn ($v, $k) => $k.'='.round($v * 100, 1).'%')->implode(' · ') }}</p>
                    @endif
                </section>
            @endif

            @php
                $weatherLocation = $weather['location'] ?? [];
                $currentWeather = $weather['current'] ?? [];
                $airQuality = $weather['air_quality'] ?? [];
                $weatherUnavailable = isset($weather['http_status']) || isset($weather['error']);
            @endphp
            <section class="ac-card ac-card-pad ac-rise" style="--i:0">
                <div class="ac-card-head">
                    <div>
                        <h3 class="ac-card-title"><iconify-icon icon="lucide:cloud-sun"></iconify-icon> Météo de l’exploitation</h3>
                        <p class="ac-card-sub">{{ $weatherLocation['name'] ?? $farm->location }} · données collectées et historisées par le service météo</p>
                    </div>
                    @if (! $weatherUnavailable && isset($weather['stale']))
                        <span class="ac-badge {{ $weather['stale'] ? 'tone-warn' : 'tone-success' }}">
                            {{ $weather['stale'] ? 'Données anciennes' : 'À jour' }}
                        </span>
                    @endif
                </div>

                @if ($weatherUnavailable)
                    <div class="ac-alert ac-alert--danger">
                        {{ $weather['detail'] ?? $weather['message'] ?? 'Les données météo sont indisponibles pour le moment.' }}
                    </div>
                @elseif (empty($weatherLocation['latitude']) || empty($weatherLocation['longitude']))
                    <div class="ac-empty"><iconify-icon icon="lucide:map-pin"></iconify-icon> Les coordonnées GPS de cette exploitation ne sont pas encore configurées.</div>
                @else
                    @if (! empty($weather['last_updated_at']))
                        <p class="ac-card-sub">Dernière actualisation : {{ \Illuminate\Support\Carbon::parse($weather['last_updated_at'])->format('d/m/Y H:i') }}</p>
                    @endif

                    @if (! ($weather['enabled'] ?? false))
                        <div class="ac-alert ac-alert--danger">La collecte OpenWeather est désactivée ou sa configuration locale est incomplète.</div>
                    @endif

                    @if (empty($currentWeather))
                        <div class="ac-empty">Aucune observation météo actuelle n’est encore disponible.</div>
                    @else
                        @if ($weather['freshness_by_type']['current']['stale'] ?? false)
                            <div class="ac-alert ac-alert--danger">La dernière observation météo actuelle est ancienne.</div>
                        @endif
                        <div class="ac-detail-grid">
                            <div class="ac-detail"><small>Température</small><strong>{{ $currentWeather['temperature_c'] ?? '—' }} °C</strong></div>
                            <div class="ac-detail"><small>Humidité</small><strong>{{ $currentWeather['humidity_pct'] ?? '—' }} %</strong></div>
                            <div class="ac-detail"><small>Pression</small><strong>{{ $currentWeather['pressure_hpa'] ?? '—' }} hPa</strong></div>
                            <div class="ac-detail"><small>Vent</small><strong>{{ $currentWeather['wind_speed_ms'] ?? '—' }} m/s · {{ $currentWeather['wind_direction_deg'] ?? '—' }}°</strong></div>
                            <div class="ac-detail"><small>Couverture nuageuse</small><strong>{{ $currentWeather['cloud_cover_pct'] ?? '—' }} %</strong></div>
                            <div class="ac-detail"><small>Précipitations</small><strong>{{ $currentWeather['precipitation_mm'] ?? '—' }} mm</strong></div>
                            <div class="ac-detail"><small>Min. / max.</small><strong>{{ $currentWeather['temperature_min_c'] ?? '—' }} / {{ $currentWeather['temperature_max_c'] ?? '—' }} °C</strong></div>
                            <div class="ac-detail"><small>Conditions</small><strong>{{ $currentWeather['description'] ?? $currentWeather['weather_condition'] ?? '—' }}</strong></div>
                        </div>
                    @endif

                    <div class="ac-form-grid ac-form-grid--2">
                        <div>
                            <h4 class="ac-card-title">Historique des observations mesurées</h4>
                            @if (empty($weather['history']))
                                <div class="ac-empty">Aucune observation réelle historisée.</div>
                            @else
                                <div class="ac-table-wrap"><table class="ac-table">
                                    <thead><tr><th>Date / heure</th><th>Coordonnées</th><th>Temp.</th><th>Humidité</th><th>Pluie</th></tr></thead>
                                    <tbody>
                                    @foreach ($weather['history'] as $observation)
                                        <tr>
                                            <td>{{ \Illuminate\Support\Carbon::parse($observation['observed_at'])->format('d/m/Y H:i') }}</td>
                                            <td>{{ $observation['latitude'] ?? '—' }}, {{ $observation['longitude'] ?? '—' }}</td>
                                            <td>{{ $observation['temperature_c'] ?? '—' }} °C</td>
                                            <td>{{ $observation['humidity_pct'] ?? '—' }} %</td>
                                            <td>{{ $observation['precipitation_mm'] ?? '—' }} mm</td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table></div>
                            @endif
                        </div>
                        <div>
                            <h4 class="ac-card-title">Prévisions · intervalles de 3 heures
                                @if ($weather['freshness_by_type']['forecast']['stale'] ?? false)
                                    <span class="ac-badge tone-warn">Anciennes</span>
                                @endif
                            </h4>
                            @if (empty($weather['forecast']))
                                <div class="ac-empty">Aucune prévision disponible.</div>
                            @else
                                <div class="ac-table-wrap"><table class="ac-table">
                                    <thead><tr><th>Date / heure</th><th>Conditions</th><th>Temp.</th><th>Humidité</th><th>Pluie</th></tr></thead>
                                    <tbody>
                                    @foreach ($weather['forecast'] as $forecast)
                                        <tr>
                                            <td>{{ \Illuminate\Support\Carbon::parse($forecast['observed_at'])->format('d/m H:i') }}</td>
                                            <td>{{ $forecast['description'] ?? $forecast['weather_condition'] ?? '—' }}</td>
                                            <td>{{ $forecast['temperature_c'] ?? '—' }} °C</td>
                                            <td>{{ $forecast['humidity_pct'] ?? '—' }} %</td>
                                            <td>{{ $forecast['precipitation_mm'] ?? '—' }} mm</td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table></div>
                            @endif
                        </div>
                        <div>
                            <h4 class="ac-card-title"><iconify-icon icon="lucide:wind"></iconify-icon> Qualité de l’air
                                @if ($weather['freshness_by_type']['air_quality']['stale'] ?? false)
                                    <span class="ac-badge tone-warn">Ancienne</span>
                                @endif
                            </h4>
                            @if (empty($airQuality))
                                <div class="ac-empty">Aucune mesure de qualité de l’air disponible.</div>
                            @else
                                <div class="ac-detail-grid">
                                    <div class="ac-detail"><small>AQI</small><strong>{{ $airQuality['aqi'] ?? '—' }}</strong></div>
                                    <div class="ac-detail"><small>PM2.5 / PM10</small><strong>{{ $airQuality['pm2_5'] ?? '—' }} / {{ $airQuality['pm10'] ?? '—' }} µg/m³</strong></div>
                                    <div class="ac-detail"><small>CO / NO</small><strong>{{ $airQuality['co'] ?? '—' }} / {{ $airQuality['no'] ?? '—' }} µg/m³</strong></div>
                                    <div class="ac-detail"><small>NO₂ / O₃</small><strong>{{ $airQuality['no2'] ?? '—' }} / {{ $airQuality['o3'] ?? '—' }} µg/m³</strong></div>
                                    <div class="ac-detail"><small>SO₂ / NH₃</small><strong>{{ $airQuality['so2'] ?? '—' }} / {{ $airQuality['nh3'] ?? '—' }} µg/m³</strong></div>
                                </div>
                            @endif
                        </div>
                    </div>

                    <p class="ac-card-sub">
                        {{ $weather['ml_context']['observed_records_available'] ?? 0 }} observations réelles disponibles pour un futur jeu agricole. Les prévisions sont exclues de l’historique mesuré ; le modèle de rendement actif ne consomme pas encore ces variables.
                    </p>
                @endif

                @if (auth()->user()->isPlatformAdmin() || auth()->user()->roleInFarm($farm) === \App\Enums\FarmRole::Manager)
                    <div class="ac-form-grid ac-form-grid--2">
                        <form method="POST" action="{{ route('ml.weather.location', $farm) }}" class="ac-form" x-data="{ sending: false }" @submit="sending = true">
                            @csrf
                            <h4>Coordonnées GPS</h4>
                            <label>Latitude<input name="latitude" type="number" step="0.000001" min="-90" max="90" value="{{ old('latitude', $weatherLocation['latitude'] ?? '') }}" class="ac-input ac-input--plain" required></label>
                            <label>Longitude<input name="longitude" type="number" step="0.000001" min="-180" max="180" value="{{ old('longitude', $weatherLocation['longitude'] ?? '') }}" class="ac-input ac-input--plain" required></label>
                            <button type="submit" class="ac-btn ac-btn--ghost" :disabled="sending"><iconify-icon icon="lucide:map-pin"></iconify-icon> <span x-text="sending ? 'Enregistrement...' : 'Enregistrer la localisation'">Enregistrer la localisation</span></button>
                        </form>
                        @if (auth()->user()->isPlatformAdmin())
                            <form method="POST" action="{{ route('ml.weather.sync', $farm) }}" class="ac-form" x-data="{ sending: false }" @submit="sending = true">
                                @csrf
                                <h4>Collecte manuelle</h4>
                                <label>Type de données
                                    <select name="data_type" class="ac-input ac-input--plain">
                                        <option value="current">Météo actuelle</option>
                                        <option value="forecast">Prévisions sur 5 jours</option>
                                        <option value="air_quality">Qualité de l’air</option>
                                    </select>
                                </label>
                                <button type="submit" class="ac-btn ac-btn--primary" :disabled="sending"><iconify-icon icon="lucide:refresh-cw"></iconify-icon> <span x-text="sending ? 'Synchronisation...' : 'Synchroniser'">Synchroniser</span></button>
                            </form>
                        @endif
                    </div>
                @endif
            </section>

            <section class="ac-card ac-card-pad ac-rise" style="--i:1">
                <div class="ac-card-head"><div><h3 class="ac-card-title">Qualité du compost</h3><p class="ac-card-sub">Estimation selon les données saisies</p></div></div>
                <form method="POST" action="{{ route('ml.compost', $farm) }}" class="ac-form">
                    @csrf
                    <div class="ac-form-grid ac-form-grid--3">
                        <label>Température (°C)<input name="temperature_c" type="number" step="0.1" min="-50" max="150" class="ac-input ac-input--plain" required></label>
                        <label>Humidité (%)<input name="humidity_pct" type="number" step="0.1" min="0" max="100" class="ac-input ac-input--plain" required></label>
                        <label>pH<input name="ph" type="number" step="0.1" min="0" max="14" class="ac-input ac-input--plain" required></label>
                        <label>Durée (jours)<input name="duration_days" type="number" min="1" max="365" class="ac-input ac-input--plain" required></label>
                        <label>Matière<input name="material_type" type="text" class="ac-input ac-input--plain" value="mixed" maxlength="100" required></label>
                    </div>
                    <button type="submit" class="ac-btn ac-btn--primary"><iconify-icon icon="lucide:brain-circuit"></iconify-icon> Prédire la qualité</button>
                </form>
            </section>

            <section class="ac-card ac-card-pad ac-rise" style="--i:2">
                <div class="ac-card-head"><div><h3 class="ac-card-title">Maturation du compost</h3><p class="ac-card-sub">Nombre de jours restants estimé</p></div></div>
                <form method="POST" action="{{ route('ml.maturation', $farm) }}" class="ac-form">
                    @csrf
                    <div class="ac-form-grid ac-form-grid--3">
                        <label>Température (°C)<input name="temperature_c" type="number" step="0.1" class="ac-input ac-input--plain" required></label>
                        <label>Humidité (%)<input name="humidity_pct" type="number" step="0.1" class="ac-input ac-input--plain" required></label>
                        <label>pH<input name="ph" type="number" step="0.1" class="ac-input ac-input--plain" required></label>
                        <label>Matière<input name="material_type" type="text" class="ac-input ac-input--plain" value="mixed" required></label>
                    </div>
                    <button type="submit" class="ac-btn ac-btn--primary"><iconify-icon icon="lucide:hourglass"></iconify-icon> Estimer la maturation</button>
                </form>
            </section>

            <section class="ac-card ac-card-pad ac-rise" style="--i:3">
                <div class="ac-card-head"><div><h3 class="ac-card-title">Stocks et rendement</h3><p class="ac-card-sub">Prévisions séparées des seuils métier</p></div></div>
                <div class="ac-form-grid ac-form-grid--2">
                    <form method="POST" action="{{ route('ml.inventory', $farm) }}" class="ac-form">
                        @csrf
                        <h4>Prévision de stock</h4>
                        @foreach ([['initial_stock','Stock initial'],['entries','Entrées'],['outputs','Sorties'],['consumption_history','Historique consommation'],['usage_frequency','Fréquence']] as [$name,$label])
                            <label>{{ $label }}<input name="{{ $name }}" type="number" step="0.01" min="0" class="ac-input ac-input--plain" required></label>
                        @endforeach
                        <label>Type de produit<input name="product_type" type="text" class="ac-input ac-input--plain" value="compost" required></label>
                        <label>Période (mois)<input name="period" type="number" min="1" max="12" class="ac-input ac-input--plain" value="{{ now()->month }}" required></label>
                        <button type="submit" class="ac-btn ac-btn--primary"><iconify-icon icon="lucide:package-search"></iconify-icon> Prévoir le stock</button>
                    </form>
                    <form method="POST" action="{{ route('ml.yield', $farm) }}" class="ac-form">
                        @csrf
                        <h4>Rendement agricole</h4>
                        <label>Surface (ha)<input name="area_ha" type="number" step="0.01" min="0.0001" class="ac-input ac-input--plain" required></label>
                        <label>Culture<input name="crop" type="text" class="ac-input ac-input--plain" value="tomato" required></label>
                        <label>Saison<select name="season" class="ac-input ac-input--plain"><option value="dry">Sèche</option><option value="rainy">Pluvieuse</option></select></label>
                        <label>Semences kg<input name="seeds_kg" type="number" step="0.01" min="0" class="ac-input ac-input--plain"></label>
                        <label>Engrais kg<input name="fertilizer_kg" type="number" step="0.01" min="0" class="ac-input ac-input--plain"></label>
                        <label>Indice irrigation<input name="irrigation_index" type="number" step="0.01" min="0" class="ac-input ac-input--plain"></label>
                        <button type="submit" class="ac-btn ac-btn--primary"><iconify-icon icon="lucide:wheat"></iconify-icon> Estimer le rendement</button>
                    </form>
                </div>
            </section>

            <section class="ac-card ac-card-pad ac-rise" style="--i:4">
                <div class="ac-card-head"><div><h3 class="ac-card-title">Déchets et exploitations</h3><p class="ac-card-sub">Classification supervisée ou regroupement mathématique</p></div></div>
                <div class="ac-form-grid ac-form-grid--2">
                    <form method="POST" action="{{ route('ml.waste', $farm) }}" class="ac-form">
                        @csrf
                        <label>Quantité kg<input name="quantity_kg" type="number" step="0.01" min="0" class="ac-input ac-input--plain" required></label>
                        <label>Humidité %<input name="humidity_pct" type="number" step="0.1" min="0" max="100" class="ac-input ac-input--plain" required></label>
                        <label>Origine<input name="origin" type="text" class="ac-input ac-input--plain" value="garden" required></label>
                        <label>Opération<select name="operation" class="ac-input ac-input--plain"><option value="classification">Classification</option><option value="clustering">Clustering</option></select></label>
                        <button type="submit" class="ac-btn ac-btn--primary">Analyser les déchets</button>
                    </form>
                    <form method="POST" action="{{ route('ml.farms.segmentation', $farm) }}" class="ac-form">
                        @csrf
                        <label>Surface ha<input name="surface_ha" type="number" step="0.01" min="0" class="ac-input ac-input--plain" required></label>
                        <label>Production annuelle t<input name="annual_production_t" type="number" step="0.01" min="0" class="ac-input ac-input--plain" required></label>
                        <label>Type<input name="farm_type" type="text" class="ac-input ac-input--plain" value="mixed" required></label>
                        <label>Score ressources<input name="resource_score" type="number" step="0.1" min="0" max="100" class="ac-input ac-input--plain" required></label>
                        <label>Score activité<input name="activity_score" type="number" step="0.1" min="0" max="100" class="ac-input ac-input--plain" required></label>
                        <button type="submit" class="ac-btn ac-btn--primary">Segmenter l’exploitation</button>
                    </form>
                </div>
            </section>

            <section class="ac-card ac-card-pad ac-rise" style="--i:5">
                <div class="ac-card-head"><div><h3 class="ac-card-title">Historique des prédictions</h3><p class="ac-card-sub">Traçabilité locale des appels au service ML</p></div></div>
                @if ($history->isEmpty())
                    <div class="ac-empty"><iconify-icon icon="lucide:history"></iconify-icon>Aucune prédiction enregistrée.</div>
                @else
                    <div class="ac-table-wrap"><table class="ac-table"><thead><tr><th>Date</th><th>Type</th><th>Résultat</th><th>Modèle</th></tr></thead><tbody>
                    @foreach ($history as $item)
                        <tr><td>{{ $item->created_at->format('d/m/Y H:i') }}</td><td>{{ $item->prediction_type }}</td><td><strong>{{ json_encode($item->result['prediction'] ?? $item->result) }}</strong></td><td>{{ $item->model_name }} v{{ $item->model_version }}</td></tr>
                    @endforeach
                    </tbody></table></div>
                @endif
            </section>
        </div>

        <aside class="ac-stack">
            <section class="ac-card ac-card-pad">
                <div class="ac-card-head"><div><h3 class="ac-card-title">État du service</h3><p class="ac-card-sub">Modèles disponibles</p></div><span class="ac-badge {{ ($status['status'] ?? '') === 'ready' ? 'tone-success' : 'tone-warn' }}">{{ $status['status'] ?? 'indisponible' }}</span></div>
                <div class="ac-detail-grid"><div class="ac-detail"><small>Modèles</small><strong>{{ $status['count'] ?? 0 }}</strong></div><div class="ac-detail"><small>Service</small><strong>Django</strong></div></div>
            </section>

            @if (auth()->user()->isPlatformAdmin() || auth()->user()->roleInFarm($farm) === \App\Enums\FarmRole::Manager)
                <section class="ac-card ac-card-pad">
                    <h3 class="ac-card-title">Administration ML</h3>
                    <form method="POST" action="{{ route('ml.train', $farm) }}" class="ac-form">
                        @csrf
                        <label>Mode<select name="mode" class="ac-input ac-input--plain"><option value="synthetic">Synthétique</option><option value="real">Réel uniquement</option><option value="hybrid">Hybride</option></select></label>
                        <label>Proportion réelle (0 à 1)<input name="real_ratio" type="number" step="0.05" min="0" max="1" value="0.3" class="ac-input ac-input--plain"></label>
                        <button type="submit" class="ac-btn ac-btn--primary"><iconify-icon icon="lucide:play"></iconify-icon> Évaluer un entraînement</button>
                    </form>
                    <form method="POST" action="{{ route('ml.sync', $farm) }}" class="ac-form" style="margin-top:16px">
                        @csrf
                        <label>Domaine<select name="domain" class="ac-input ac-input--plain"><option value="compost">Qualité du compost</option><option value="compost_maturation">Maturation du compost</option><option value="inventory">Stocks</option><option value="agriculture">Agriculture</option><option value="farms">Exploitations</option><option value="waste">Déchets</option></select></label>
                        <button type="submit" class="ac-btn ac-btn--ghost"><iconify-icon icon="lucide:refresh-cw"></iconify-icon> Synchroniser</button>
                    </form>
                </section>
            @endif
        </aside>
    </div>
</x-app-layout>
