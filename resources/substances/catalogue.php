<?php

declare(strict_types=1);

/*
 * Built-in substances. Every figure is quoted from the cited source, retrieved on the date given.
 *
 * density: [mass, volume] as written by the source (e.g. King Arthur's "1/2 cup = 156 g").
 * energy:  [energy, per] content per volume or mass, with its basis.
 * co2:     [CO₂ mass, per] combustion emissions.
 * molarMass: [mass, amount] for converting moles, and mmol/L to mg/dL.
 */

$kingArthur = 'King Arthur Baking, Ingredient Weight Chart: https://www.kingarthurbaking.com/learn/ingredient-weight-chart (retrieved 2026-10-01)';
$usgs = 'USGS Water Science School, Water Density ("1 gram per cubic centimeter"): https://www.usgs.gov/water-science-school/science/water-density (retrieved 2026-10-01)';
$cldrGlucose = 'Unicode CLDR units.xml, glucose_molar_mass 180.1557 g/mol, from CIAAW Standard Atomic Weights 2019: https://github.com/unicode-org/cldr/blob/main/common/supplemental/units.xml (retrieved 2026-11-05)';
$epaHub = 'US EPA, Emission Factors for Greenhouse Gas Inventories (GHG Emission Factors Hub, 15 January 2025), Tables 1 and 2: https://www.epa.gov/system/files/documents/2025-01/ghg-emission-factors-hub-2025.pdf (retrieved 2026-12-08)';
$desnz = 'UK DESNZ, Government Greenhouse Gas Conversion Factors for Company Reporting 2025, condensed set, "Fuel properties" sheet: https://www.gov.uk/government/publications/greenhouse-gas-reporting-conversion-factors-2025 (retrieved 2026-12-08)';

$ingredient = fn (string $name, array $aliases, string $mass, string $volume) => [
    'name' => $name,
    'aliases' => $aliases,
    'density' => [$mass, $volume],
    'sources' => ['density' => $kingArthur],
];

/*
 * Fuels share one energy basis: the higher heating value per gallon from Table 1 of
 * the EPA hub, which quotes million Btu (MMBtu). CO₂ is the hub's kg per gallon,
 * from Table 2 (mobile combustion) for road fuels and Table 1 otherwise. Densities
 * come from DESNZ, written as the source does: litres per tonne, or kg/m³ where
 * it quotes that first.
 */
$fuel = fn (string $name, array $aliases, string $mmbtuPerGallon, string $kgCo2PerGallon, array $density, string $hubRow) => [
    'name' => $name,
    'aliases' => $aliases,
    'density' => $density,
    'energy' => [$mmbtuPerGallon.'e6 BTU', '1 gal'],
    'energyBasis' => "higher heating value (EPA GHG Emission Factors Hub, Table 1, {$hubRow})",
    'co2' => [$kgCo2PerGallon.' kg', '1 gal'],
    'sources' => ['density' => $desnz, 'energy' => $epaHub, 'co2' => $epaHub],
];

return [
    [
        'name' => 'water',
        'aliases' => [],
        'density' => ['1 g', '1 mL'],
        'sources' => ['density' => $usgs],
    ],
    $ingredient('milk', ['fresh milk', 'whole milk'], '227 g', '1 cup'),
    $ingredient('heavy cream', ['cream', 'double cream', 'whipping cream', 'light cream', 'half and half', 'half & half'], '227 g', '1 cup'),
    $ingredient('yogurt', ['yoghurt', 'yogourt'], '227 g', '1 cup'),
    $ingredient('all-purpose flour', ['all purpose flour', 'flour', 'plain flour', 'ap flour'], '120 g', '1 cup'),
    $ingredient('bread flour', ['strong flour', 'strong white flour'], '120 g', '1 cup'),
    $ingredient('whole wheat flour', ['wholewheat flour', 'whole-wheat flour', 'wholemeal flour'], '113 g', '1 cup'),
    $ingredient('granulated sugar', ['sugar', 'white sugar', 'granulated white sugar'], '198 g', '1 cup'),
    $ingredient('superfine sugar', ['caster sugar', 'castor sugar', "baker's special sugar"], '190 g', '1 cup'),
    $ingredient('brown sugar', ['packed brown sugar', 'light brown sugar', 'dark brown sugar'], '213 g', '1 cup'),
    $ingredient("confectioners' sugar", ['confectioners sugar', 'powdered sugar', 'icing sugar'], '113 g', '1 cup'),
    $ingredient('butter', [], '113 g', '8 tbsp'),
    $ingredient('honey', [], '21 g', '1 tbsp'),
    $ingredient('maple syrup', [], '156 g', '1/2 cup'),
    $ingredient('olive oil', [], '50 g', '1/4 cup'),
    $ingredient('vegetable oil', ['oil', 'canola oil', 'sunflower oil'], '198 g', '1 cup'),
    $ingredient('rolled oats', ['oats', 'old-fashioned oats', 'quick oats', 'porridge oats'], '89 g', '1 cup'),
    $ingredient('long grain rice', ['rice', 'white rice', 'uncooked rice', 'dry rice'], '99 g', '1/2 cup'),
    $ingredient('cocoa powder', ['cocoa', 'unsweetened cocoa'], '42 g', '1/2 cup'),
    $ingredient('table salt', ['salt'], '18 g', '1 tbsp'),
    $ingredient('baking powder', [], '4 g', '1 tsp'),
    $ingredient('baking soda', ['bicarbonate of soda', 'bicarb', 'sodium bicarbonate'], '3 g', '1/2 tsp'),
    $ingredient('cornstarch', ['corn starch', 'cornflour'], '28 g', '1/4 cup'),
    $ingredient('chocolate chips', ['chocolate chip', 'choc chips'], '170 g', '1 cup'),
    $ingredient('peanut butter', [], '135 g', '1/2 cup'),
    $ingredient('chopped walnuts', ['walnuts', 'walnut'], '113 g', '1 cup'),
    $ingredient('diced pecans', ['pecans', 'pecan', 'chopped pecans'], '57 g', '1/2 cup'),

    // DESNZ "Petrol (100% mineral petrol)": 1348 litres/tonne. Table 2 "Motor Gasoline": 8.78 kg CO₂/gal.
    $fuel('gasoline', ['petrol', 'motor gasoline', 'gasolene'], '0.125', '8.78', ['1000 kg', '1348 L'], 'Motor Gasoline'),
    // Table 1 lists diesel as "Distillate Fuel Oil No. 2"; Table 2's "Diesel Fuel" factor
    // (10.21 kg CO₂/gal) is the same fuel. DESNZ "Diesel (100% mineral diesel)": 1204 litres/tonne.
    $fuel('diesel', ['diesel fuel', 'low sulfur diesel', 'derv'], '0.138', '10.21', ['1000 kg', '1204 L'], 'Distillate Fuel Oil No. 2'),
    [
        'name' => 'glucose',
        'aliases' => ['blood glucose', 'blood sugar', 'dextrose', 'd-glucose'],
        'molarMass' => ['180.1557 g', '1 mol'],
        'sources' => ['molarMass' => $cldrGlucose],
    ],
    // DESNZ "Burning Oil": 1246 litres/tonne.
    $fuel('kerosene', ['paraffin', 'paraffin oil', 'lamp oil'], '0.135', '10.15', ['1000 kg', '1246 L'], 'Kerosene'),
    // DESNZ "Aviation Turbine Fuel": 1250 litres/tonne.
    $fuel('jet fuel', ['kerosene-type jet fuel', 'jet a', 'jet a-1', 'avtur', 'aviation kerosene'], '0.135', '9.75', ['1000 kg', '1250 L'], 'Kerosene-Type Jet Fuel'),
    // DESNZ "Gas Oil": 1171 litres/tonne.
    $fuel('heating oil', ['home heating oil', 'fuel oil', 'distillate fuel oil', 'distillate fuel oil no. 2', 'gas oil'], '0.138', '10.21', ['1000 kg', '1171 L'], 'Distillate Fuel Oil No. 2'),
    // DESNZ "Propane": 1942 litres/tonne (liquid).
    $fuel('propane', ['liquid propane'], '0.091', '5.72', ['1000 kg', '1942 L'], 'Propane'),
    // DESNZ "Bioethanol": 794 kg/m³.
    $fuel('ethanol', ['ethyl alcohol', 'e100'], '0.084', '5.75', ['794 kg', '1000 L'], 'Ethanol (100%)'),
    // DESNZ "Biodiesel (ME)": 890 kg/m³.
    $fuel('biodiesel', ['b100'], '0.128', '9.45', ['890 kg', '1000 L'], 'Biodiesel (100%)'),
];
