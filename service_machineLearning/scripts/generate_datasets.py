from pathlib import Path
import numpy as np
import pandas as pd

SEED = 2026
OUT = Path(__file__).resolve().parents[1] / 'datasets' / 'synthetic'


def missing(frame: pd.DataFrame, rate: float) -> pd.DataFrame:
    result = frame.copy()
    mask = np.random.default_rng(SEED).random(result.shape) < rate
    result = result.mask(mask)
    return result


def generate() -> None:
    OUT.mkdir(parents=True, exist_ok=True)
    rng = np.random.default_rng(SEED)
    n = 600

    temperature = rng.normal(52, 8, n).clip(25, 75)
    humidity = rng.normal(58, 10, n).clip(25, 90)
    ph = rng.normal(7.1, 0.7, n).clip(4.5, 9.5)
    duration = rng.integers(14, 91, n)
    material = rng.choice(['green_waste', 'manure', 'crop_residue', 'mixed'], n)
    quality_score = (
        0.9 * temperature
        - 0.03 * (temperature - 55) ** 2
        + 0.08 * humidity
        - 0.35 * np.abs(ph - 7.0)
        + 0.015 * duration
        + rng.normal(0, 4, n)
    )
    quality = pd.cut(quality_score, bins=[-np.inf, 35, 55, np.inf], labels=['low', 'medium', 'high'])
    compost = pd.DataFrame({'batch_id': np.arange(1, n + 1), 'temperature_c': temperature, 'humidity_pct': humidity, 'ph': ph, 'duration_days': duration, 'material_type': material, 'quality': quality.astype(str)})

    start = pd.Timestamp('2025-01-01') + pd.to_timedelta(rng.integers(0, 300, n), unit='D')
    maturity = duration + rng.integers(-8, 9, n)
    maturation = pd.DataFrame({'batch_id': np.arange(1, n + 1), 'start_date': start, 'temperature_c': temperature, 'humidity_pct': humidity, 'ph': ph, 'material_type': material, 'remaining_days': maturity.clip(1, 120)})

    inventory = pd.DataFrame({
        'item_id': np.arange(1, n + 1),
        'initial_stock': rng.uniform(10, 1000, n),
        'entries': rng.uniform(0, 300, n),
        'outputs': rng.uniform(0, 250, n),
        'consumption_history': rng.uniform(5, 200, n),
        'product_type': rng.choice(['seed', 'fertilizer', 'compost', 'feed'], n),
        'period': rng.integers(1, 13, n),
        'usage_frequency': rng.uniform(0.2, 5, n),
    })
    inventory['future_stock'] = (inventory.initial_stock + inventory.entries - inventory.outputs - inventory.consumption_history * 0.35).clip(0)

    area = rng.uniform(0.5, 30, n)
    seeds = rng.uniform(20, 350, n)
    fertilizer = rng.uniform(0, 600, n)
    irrigation = rng.uniform(0, 1, n)
    crop = rng.choice(['maize', 'wheat', 'tomato', 'rice'], n)
    yield_t_ha = (1.2 + 0.05 * area + 0.002 * seeds + 0.0015 * fertilizer + 0.8 * irrigation + rng.normal(0, 0.7, n)).clip(0.2)
    agriculture = pd.DataFrame({'campaign_id': np.arange(1, n + 1), 'area_ha': area, 'crop': crop, 'season': rng.choice(['dry', 'rainy'], n), 'seeds_kg': seeds, 'fertilizer_kg': fertilizer, 'irrigation_index': irrigation, 'yield_t_ha': yield_t_ha})

    origin = rng.choice(['kitchen', 'farm', 'market', 'garden'], n)
    waste_type = rng.choice(['green', 'animal', 'food', 'mixed'], n)
    quantity = rng.uniform(1, 500, n)
    waste_humidity = rng.uniform(20, 85, n)
    waste = pd.DataFrame({'waste_id': np.arange(1, n + 1), 'waste_type': waste_type, 'quantity_kg': quantity, 'humidity_pct': waste_humidity, 'origin': origin})

    farms = pd.DataFrame({
        'farm_id': np.arange(1, n + 1),
        'surface_ha': rng.uniform(0.5, 100, n),
        'annual_production_t': rng.uniform(1, 500, n),
        'farm_type': rng.choice(['crop', 'livestock', 'mixed'], n),
        'resource_score': rng.uniform(0, 100, n),
        'activity_score': rng.uniform(0, 100, n),
    })

    for name, frame in [('compost', compost), ('compost_maturation', maturation), ('inventory', inventory), ('agriculture', agriculture), ('waste', waste), ('farms', farms)]:
        missing(frame, 0.01).to_csv(OUT / f'{name}.csv', index=False)


if __name__ == '__main__':
    generate()
