<?php

declare(strict_types=1);

namespace logburnercost\ukstovesizing\services;

class StoveSizingService
{
    public const VERSION = 'v1.2';
    public const DATA_AS_OF = '2026-09-10';
    public const DISCLAIMER = 'Illustrative UK planning estimate only — not HETAS certification, Building Control sign-off, a binding installer quote, or a site survey.';
    public const OGL_ATTRIBUTION = 'Contains public sector information from UK Building Regulations Approved Document J (England, 2010 with 2013 & 2022 amendments), licensed under the Open Government Licence v3.0. Wales, Scotland and Northern Ireland maintain separate building standards.';

    private static bool $assetsEmitted = false;
    private ?array $refData = null;

    public static function resetAssetFlag(): void
    {
        self::$assetsEmitted = false;
    }

    public function getReferenceData(): array
    {
        if ($this->refData === null) {
            $path = dirname(__DIR__) . '/data/stove-reference.json';
            $raw = file_get_contents($path);
            $decoded = is_string($raw) ? json_decode($raw, true) : null;
            $this->refData = is_array($decoded) ? $decoded : [];
        }
        return $this->refData;
    }

    public function getRegionalMultiplier(string $postcode): array
    {
        $data = $this->getReferenceData();
        $regions = $data['regions'] ?? [];
        $clean = preg_replace('/\s+/', '', strtoupper(trim($postcode))) ?? '';
        if (preg_match('/^[A-Z]+/', $clean, $m) === 1) {
            $lead = $m[0];
            foreach ([2, 1] as $len) {
                $prefix = substr($lead, 0, $len);
                if (isset($regions[$prefix])) {
                    return [
                        'multiplier' => (float)$regions[$prefix][0],
                        'label' => (string)$regions[$prefix][1],
                    ];
                }
            }
        }
        return ['multiplier' => 1.0, 'label' => 'UK (baseline)'];
    }

    public function computeRecommendedKw(float $roomVolumeM3, string $insulation = 'mid'): array
    {
        $data = $this->getReferenceData();
        $coeffs = $data['insulation'] ?? ['pre1919' => 10, 'mid' => 14, 'post2006' => 20];
        $vol = max(1.0, min(1000.0, $roomVolumeM3));
        $band = isset($coeffs[$insulation]) ? $insulation : 'mid';
        $coeff = (float)$coeffs[$band];
        $point = $vol / $coeff;
        $minKw = round(max(4.0, min(8.0, $point * 0.85)), 1, PHP_ROUND_HALF_UP);
        $maxKw = round(max(4.0, min(8.0, $point * 1.15)), 1, PHP_ROUND_HALF_UP);

        return [
            'roomVolumeM3' => round($vol, 2),
            'insulation' => $band,
            'coefficient' => $coeff,
            'pointKw' => round($point, 2, PHP_ROUND_HALF_UP),
            'recommendedMinKw' => $minKw,
            'recommendedMaxKw' => $maxKw,
            'disclaimer' => self::DISCLAIMER,
        ];
    }

    public function calculateInstallCost(
        string $postcode = 'B1 1AA',
        float $roomVolumeM3 = 42.0,
        string $insulation = 'mid',
        string $chimneyStatus = 'existing-needs-liner',
        string $stoveTier = 'mid',
        bool $multifuel = false
    ): array {
        $data = $this->getReferenceData();
        $stoves = $data['stoveTiers'];
        $chimneys = $data['chimneyCosts'];
        $labours = $data['labourBase'];
        $fixed = $data['fixedSum'];

        $tier = isset($stoves[$stoveTier]) ? $stoveTier : 'mid';
        $chim = isset($chimneys[$chimneyStatus]) ? $chimneyStatus : 'existing-needs-liner';
        $region = $this->getRegionalMultiplier($postcode);
        $linerMult = $multifuel ? 1.3 : 1.0;

        $st = $stoves[$tier];
        $ch = $chimneys[$chim];
        $lb = $labours[$chim];

        $low = (int)round($st[0] + ($ch[0] * $linerMult) + ($lb[0] * $region['multiplier']) + $fixed[0], 0, PHP_ROUND_HALF_UP);
        $mid = (int)round($st[1] + ($ch[1] * $linerMult) + ($lb[1] * $region['multiplier']) + $fixed[1], 0, PHP_ROUND_HALF_UP);
        $high = (int)round($st[2] + ($ch[2] * $linerMult) + ($lb[2] * $region['multiplier']) + $fixed[2], 0, PHP_ROUND_HALF_UP);

        return [
            'totalLowGbp' => $low,
            'totalMidGbp' => $mid,
            'totalHighGbp' => $high,
            'regionLabel' => $region['label'],
            'regionalMultiplier' => $region['multiplier'],
            'recommendedKw' => $this->computeRecommendedKw($roomVolumeM3, $insulation),
            'version' => self::VERSION,
            'dataAsOf' => self::DATA_AS_OF,
            'disclaimer' => self::DISCLAIMER,
        ];
    }

    public function checkPartJ(float $ratedOutputKw, float $airPermeability = 6.0, int $flueDiameterMm = 150): array
    {
        $kw = max(0.5, min(50.0, $ratedOutputKw));
        $flue = max(100, min(300, $flueDiameterMm));
        $ventMm2 = $airPermeability <= 5.0
            ? (int)round($kw * 550.0, 0, PHP_ROUND_HALF_UP)
            : (int)round(max(0.0, $kw - 5.0) * 550.0, 0, PHP_ROUND_HALF_UP);

        return [
            'ratedOutputKw' => $kw,
            'requiredVentAreaMm2' => $ventMm2,
            'minSingleSkinFlueClearanceMm' => $flue * 3,
            'minHearthFrontMm' => 300,
            'minHearthSideMm' => 150,
            'minSuperimposedHearthMm' => 12,
            'minConstructionalHearthMm' => 250,
            'minFlueHeightM' => 4.5,
            'coAlarmStandard' => 'BS EN 50291-1:2018',
            'attribution' => self::OGL_ATTRIBUTION,
            'disclaimer' => self::DISCLAIMER,
        ];
    }

    public function compareFuelCosts(
        float $annualUsefulKwh = 2700.0,
        float $woodGbpPerM3 = 170.0,
        float $gasPencePerKwh = 7.97,
        float $electricPencePerKwh = 26.32
    ): array {
        $kwh = max(100.0, min(100000.0, $annualUsefulKwh));
        $usefulPerM3 = 300.0 * 4.1 * 0.80; // 984.0 kWh
        $woodP = ($woodGbpPerM3 * 100.0) / $usefulPerM3;
        $gasP = $gasPencePerKwh / 0.90;

        return [
            'woodPencePerUsefulKwh' => round($woodP, 2, PHP_ROUND_HALF_UP),
            'gasPencePerUsefulKwh' => round($gasP, 2, PHP_ROUND_HALF_UP),
            'electricPencePerUsefulKwh' => round($electricPencePerKwh, 2, PHP_ROUND_HALF_UP),
            'annualWoodTotalGbp' => round((($kwh * $woodP) / 100.0) + 85.0, 2, PHP_ROUND_HALF_UP),
            'annualGasGbp' => round(($kwh * $gasP) / 100.0, 2, PHP_ROUND_HALF_UP),
            'annualElectricGbp' => round(($kwh * $electricPencePerKwh) / 100.0, 2, PHP_ROUND_HALF_UP),
            'estimatedLooseM3' => round($kwh / $usefulPerM3, 2, PHP_ROUND_HALF_UP),
            'disclaimer' => self::DISCLAIMER,
        ];
    }

    /**
     * Render a 100% offline, self-contained, zero-credit-link widget (0 <a> tags, 0 http(s):// URLs).
     */
    public function renderWidget(array $options = []): string
    {
        $theme = (($options['theme'] ?? 'paper') === 'charcoal') ? 'charcoal' : 'paper';
        $postcode = htmlspecialchars((string)($options['postcode'] ?? 'SW1A 1AA'), ENT_QUOTES, 'UTF-8');
        $volume = (float)($options['volume'] ?? 70.0);
        $insulation = (string)($options['insulation'] ?? 'mid');

        $initial = $this->calculateInstallCost($postcode, $volume, $insulation, 'existing-needs-liner', 'mid', false);
        $partJ = $this->checkPartJ(5.0, 6.0, 150);
        $fuel = $this->compareFuelCosts(2700.0, 170.0, 7.97, 26.32);

        $id = 'lbc-craft-' . substr(md5($postcode . $theme . (string)$volume), 0, 8);
        $assets = '';

        if (!self::$assetsEmitted) {
            self::$assetsEmitted = true;
            $jsonData = json_encode($this->getReferenceData(), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG);
            $assets = <<<HTML
<style data-uk-stove-sizing="css">
.ukss-wrap{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Helvetica,Arial,sans-serif;max-width:740px;border:1px solid #ddd6c7;border-radius:12px;overflow:hidden;background:#f7f5ef;color:#282d29;box-shadow:0 6px 24px rgba(24,24,27,0.08);}
.ukss-wrap.ukss-charcoal{background:#18181b;color:#f7f5ef;border-color:#3f3f46;}
.ukss-hd{background:#18181b;color:#f7f5ef;padding:16px 20px;border-bottom:3px solid #c2410c;display:flex;justify-content:space-between;align-items:center;gap:12px;}
.ukss-hd h3{margin:0;font-family:Georgia,serif;font-size:19px;font-weight:700;}
.ukss-hd span{font-size:11.5px;background:#243c33;color:#f7f5ef;padding:4px 10px;border-radius:999px;font-weight:600;}
.ukss-tabs{display:flex;background:#eee9de;border-bottom:1px solid #d6cfc1;}
.ukss-charcoal .ukss-tabs{background:#27272a;border-bottom-color:#3f3f46;}
.ukss-tab{flex:1;border:0;background:transparent;padding:11px 12px;font-weight:700;font-size:13px;cursor:pointer;color:#52525b;border-bottom:2.5px solid transparent;}
.ukss-charcoal .ukss-tab{color:#a1a1aa;}
.ukss-tab.active{background:#f7f5ef;color:#18181b;border-bottom-color:#c2410c;}
.ukss-charcoal .ukss-tab.active{background:#18181b;color:#f7f5ef;}
.ukss-body{padding:18px 20px;}
.ukss-panel{display:none;}
.ukss-panel.active{display:block;}
.ukss-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-bottom:14px;}
.ukss-grid2{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:14px;}
.ukss-field{display:flex;flex-direction:column;gap:4px;font-size:12px;font-weight:600;}
.ukss-field input,.ukss-field select{padding:8px 10px;border-radius:6px;border:1px solid #d6cfc1;background:#ffffff;color:#18181b;font-size:13.5px;}
.ukss-kpis{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-top:6px;}
.ukss-kpi{padding:13px 14px;border-radius:9px;background:#ffffff;border:1px solid #ddd6c7;}
.ukss-kpi.dark{background:#18181b;color:#f7f5ef;border-color:#18181b;}
.ukss-kpi.ember{background:#c2410c;color:#ffffff;border-color:#9a3412;}
.ukss-kpi small{display:block;font-size:10.5px;text-transform:uppercase;letter-spacing:0.05em;opacity:0.82;}
.ukss-kpi strong{display:block;font-family:Georgia,serif;font-size:22px;margin-top:4px;}
.ukss-kpi em{display:block;font-style:normal;font-size:11.5px;opacity:0.88;margin-top:2px;}
.ukss-note{margin-top:12px;font-size:11.5px;color:#57534e;background:#eee9de;padding:9px 12px;border-radius:6px;}
.ukss-charcoal .ukss-note{background:#27272a;color:#d4d4d8;}
</style>
<script data-uk-stove-sizing="js">
(function(){
  const DATA = {$jsonData};
  function regionFor(pc){
    const c = (pc||"").toUpperCase().replace(/\\s+/g,"");
    const m = c.match(/^[A-Z]+/);
    if(!m) return [1.0,"UK (baseline)"];
    const lead = m[0];
    if(DATA.regions[lead.slice(0,2)]) return DATA.regions[lead.slice(0,2)];
    if(DATA.regions[lead.slice(0,1)]) return DATA.regions[lead.slice(0,1)];
    return [1.0,"UK (baseline)"];
  }
  function initWidget(root){
    const q = (s) => root.querySelector(s);
    root.querySelectorAll(".ukss-tab").forEach((btn)=>{
      btn.addEventListener("click",()=>{
        root.querySelectorAll(".ukss-tab").forEach((b)=>b.classList.remove("active"));
        root.querySelectorAll(".ukss-panel").forEach((p)=>p.classList.remove("active"));
        btn.classList.add("active");
        q('[data-panel="'+btn.dataset.tab+'"]').classList.add("active");
      });
    });
    function recalcKw(){
      const vol = Math.max(1, Math.min(1000, parseFloat(q(".ukss-vol").value)||70));
      const ins = q(".ukss-ins").value;
      const coeff = DATA.insulation[ins] || 14;
      const pt = vol / coeff;
      const loKw = Math.round(Math.max(4, Math.min(8, pt*0.85))*10)/10;
      const hiKw = Math.round(Math.max(4, Math.min(8, pt*1.15))*10)/10;
      const [rm, rlbl] = regionFor(q(".ukss-pc").value);
      const chim = q(".ukss-chim").value;
      const tier = q(".ukss-tier").value;
      const mf = q(".ukss-mf").value === "yes" ? 1.3 : 1.0;
      const st = DATA.stoveTiers[tier];
      const ch = DATA.chimneyCosts[chim];
      const lb = DATA.labourBase[chim];
      const fx = DATA.fixedSum;
      const low = Math.round(st[0] + ch[0]*mf + lb[0]*rm + fx[0]);
      const mid = Math.round(st[1] + ch[1]*mf + lb[1]*rm + fx[1]);
      const high = Math.round(st[2] + ch[2]*mf + lb[2]*rm + fx[2]);
      q(".ukss-out-kw").textContent = loKw.toFixed(1) + "–" + hiKw.toFixed(1) + " kW";
      q(".ukss-out-pt").textContent = "Point: " + pt.toFixed(2) + " kW (" + vol.toFixed(1) + " m³)";
      q(".ukss-out-mid").textContent = "£" + mid.toLocaleString("en-GB");
      q(".ukss-out-rng").textContent = "£" + low.toLocaleString("en-GB") + " – £" + high.toLocaleString("en-GB");
      q(".ukss-out-reg").textContent = rm.toFixed(2) + "×";
      q(".ukss-out-reglbl").textContent = rlbl;
    }
    function recalcFuel(){
      const kwh = Math.max(100, parseFloat(q(".ukss-kwh").value)||2700);
      const wood = Math.max(10, parseFloat(q(".ukss-wood").value)||170);
      const gas = Math.max(0.5, parseFloat(q(".ukss-gas").value)||7.97);
      const elec = Math.max(0.5, parseFloat(q(".ukss-elec").value)||26.32);
      const wp = (wood*100)/984;
      const gp = gas/0.9;
      q(".ukss-f-woodp").textContent = wp.toFixed(2) + "p/kWh";
      q(".ukss-f-woodyr").textContent = "£" + (((kwh*wp)/100)+85).toFixed(2) + "/yr (+£85 sweep/CO)";
      q(".ukss-f-gasp").textContent = gp.toFixed(2) + "p/kWh";
      q(".ukss-f-gasyr").textContent = "£" + ((kwh*gp)/100).toFixed(2) + "/yr";
      q(".ukss-f-elecp").textContent = elec.toFixed(2) + "p/kWh";
      q(".ukss-f-elecyr").textContent = "£" + ((kwh*elec)/100).toFixed(2) + "/yr";
    }
    function recalcPj(){
      const kw = Math.max(0.5, parseFloat(q(".ukss-pj-kw").value)||5);
      const perm = Math.max(0.5, parseFloat(q(".ukss-pj-perm").value)||6);
      const flue = parseInt(q(".ukss-pj-flue").value, 10)||150;
      const vent = perm <= 5 ? Math.round(kw*550) : Math.round(Math.max(0, kw-5)*550);
      q(".ukss-pj-vent").textContent = vent.toLocaleString("en-GB") + " mm²";
      q(".ukss-pj-clr").textContent = "≥ " + (flue*3) + " mm";
    }
    [".ukss-vol",".ukss-ins",".ukss-pc",".ukss-chim",".ukss-tier",".ukss-mf"].forEach((s)=>{
      q(s).addEventListener("input", recalcKw);
      q(s).addEventListener("change", recalcKw);
    });
    [".ukss-kwh",".ukss-wood",".ukss-gas",".ukss-elec"].forEach((s)=>q(s).addEventListener("input", recalcFuel));
    [".ukss-pj-kw",".ukss-pj-perm",".ukss-pj-flue"].forEach((s)=>{
      q(s).addEventListener("input", recalcPj);
      q(s).addEventListener("change", recalcPj);
    });
  }
  document.addEventListener("DOMContentLoaded",()=>{
    document.querySelectorAll(".ukss-wrap").forEach(initWidget);
  });
})();
</script>
HTML;
        }

        $midFmt = '£' . number_format($initial['totalMidGbp']);
        $lowFmt = '£' . number_format($initial['totalLowGbp']);
        $highFmt = '£' . number_format($initial['totalHighGbp']);
        $kwRng = number_format($initial['recommendedKw']['recommendedMinKw'], 1) . '–' . number_format($initial['recommendedKw']['recommendedMaxKw'], 1) . ' kW';
        $kwPt = 'Point: ' . number_format($initial['recommendedKw']['pointKw'], 2) . ' kW (' . number_format($volume, 1) . ' m³)';
        $regMult = number_format($initial['regionalMultiplier'], 2) . '×';
        $regLbl = htmlspecialchars($initial['regionLabel'], ENT_QUOTES, 'UTF-8');
        $disc = htmlspecialchars(self::DISCLAIMER, ENT_QUOTES, 'UTF-8');
        $ogl = htmlspecialchars(self::OGL_ATTRIBUTION, ENT_QUOTES, 'UTF-8');

        return $assets . <<<HTML
<section id="{$id}" class="ukss-wrap ukss-{$theme}" aria-label="UK Stove Sizing and Part J Calculator">
  <div class="ukss-hd">
    <h3>UK Log Burner kW Sizing, Budget &amp; Part J Planner</h3>
    <span>Offline · UK Model v1.2</span>
  </div>
  <div class="ukss-tabs" role="tablist">
    <button type="button" class="ukss-tab active" data-tab="kw">kW &amp; Install Cost</button>
    <button type="button" class="ukss-tab" data-tab="fuel">Fuel Running Costs</button>
    <button type="button" class="ukss-tab" data-tab="partj">Part J Clearances</button>
  </div>
  <div class="ukss-body">
    <div class="ukss-panel active" data-panel="kw">
      <div class="ukss-grid">
        <label class="ukss-field">Room Volume (m³)<input class="ukss-vol" type="number" min="5" max="500" step="1" value="{$volume}"></label>
        <label class="ukss-field">UK Insulation Band
          <select class="ukss-ins">
            <option value="pre1919">Pre-1919 (÷10)</option>
            <option value="mid" selected>1919–2006 (÷14)</option>
            <option value="post2006">Post-2006 (÷20)</option>
          </select>
        </label>
        <label class="ukss-field">UK Postcode<input class="ukss-pc" type="text" maxlength="10" value="{$postcode}"></label>
      </div>
      <div class="ukss-grid">
        <label class="ukss-field">Chimney Status
          <select class="ukss-chim">
            <option value="existing-lined">Existing, lined</option>
            <option value="existing-needs-liner" selected>Needs flue liner</option>
            <option value="no-chimney">No chimney (twin-wall)</option>
          </select>
        </label>
        <label class="ukss-field">Stove Tier
          <select class="ukss-tier">
            <option value="entry">Entry (£500–£1.5k)</option>
            <option value="mid" selected>Mid (£1.5k–£3k)</option>
            <option value="premium">Premium (£3k–£8k)</option>
          </select>
        </label>
        <label class="ukss-field">Fuel Type
          <select class="ukss-mf">
            <option value="no" selected>Wood only (316 liner)</option>
            <option value="yes">Multifuel (904 liner +30%)</option>
          </select>
        </label>
      </div>
      <div class="ukss-kpis">
        <div class="ukss-kpi dark"><small>Recommended Output</small><strong class="ukss-out-kw">{$kwRng}</strong><em class="ukss-out-pt">{$kwPt}</em></div>
        <div class="ukss-kpi ember"><small>Installed Midpoint</small><strong class="ukss-out-mid">{$midFmt}</strong><em class="ukss-out-rng">{$lowFmt} – {$highFmt}</em></div>
        <div class="ukss-kpi"><small>Regional Labour</small><strong class="ukss-out-reg">{$regMult}</strong><em class="ukss-out-reglbl">{$regLbl}</em></div>
      </div>
      <p class="ukss-note">{$disc}</p>
    </div>

    <div class="ukss-panel" data-panel="fuel">
      <div class="ukss-grid2">
        <label class="ukss-field">Annual Useful Heat (kWh)<input class="ukss-kwh" type="number" value="2700"></label>
        <label class="ukss-field">Kiln-Dried Logs (£ / loose m³)<input class="ukss-wood" type="number" value="170"></label>
        <label class="ukss-field">Mains Gas Rate (p / kWh)<input class="ukss-gas" type="number" step="0.01" value="7.97"></label>
        <label class="ukss-field">Electricity Rate (p / kWh)<input class="ukss-elec" type="number" step="0.01" value="26.32"></label>
      </div>
      <div class="ukss-kpis">
        <div class="ukss-kpi ember"><small>Kiln-Dried Logs</small><strong class="ukss-f-woodp">{$fuel['woodPencePerUsefulKwh']}p/kWh</strong><em class="ukss-f-woodyr">£{$fuel['annualWoodTotalGbp']}/yr (+£85 sweep/CO)</em></div>
        <div class="ukss-kpi dark"><small>Mains Gas (90% Boiler)</small><strong class="ukss-f-gasp">{$fuel['gasPencePerUsefulKwh']}p/kWh</strong><em class="ukss-f-gasyr">£{$fuel['annualGasGbp']}/yr</em></div>
        <div class="ukss-kpi"><small>Direct Electric</small><strong class="ukss-f-elecp">{$fuel['electricPencePerUsefulKwh']}p/kWh</strong><em class="ukss-f-elecyr">£{$fuel['annualElectricGbp']}/yr</em></div>
      </div>
      <p class="ukss-note">Caller-supplied fuel unit rates (prefilled with UK Ofgem Q4 2026 reference defaults). {$disc}</p>
    </div>

    <div class="ukss-panel" data-panel="partj">
      <div class="ukss-grid">
        <label class="ukss-field">Stove Output (kW)<input class="ukss-pj-kw" type="number" step="0.5" value="5.0"></label>
        <label class="ukss-field">Air Perm. m³/(h·m²)<input class="ukss-pj-perm" type="number" step="0.5" value="6.0"></label>
        <label class="ukss-field">Flue Pipe Diameter (mm)
          <select class="ukss-pj-flue">
            <option value="125">125 mm (5″)</option>
            <option value="150" selected>150 mm (6″)</option>
            <option value="175">175 mm (7″)</option>
          </select>
        </label>
      </div>
      <div class="ukss-kpis">
        <div class="ukss-kpi dark"><small>J1 Permanent Air Vent</small><strong class="ukss-pj-vent">{$partJ['requiredVentAreaMm2']} mm²</strong><em>Table 1 (closed stove)</em></div>
        <div class="ukss-kpi ember"><small>J4 Single-Skin Flue</small><strong class="ukss-pj-clr">≥ {$partJ['minSingleSkinFlueClearanceMm']} mm</strong><em>3× pipe diameter</em></div>
        <div class="ukss-kpi"><small>J4 Hearth &amp; J3 CO</small><strong>≥ 300 / 150 mm</strong><em>Front/side · BS EN 50291</em></div>
      </div>
      <p class="ukss-note">{$ogl} {$disc}</p>
    </div>
  </div>
</section>
HTML;
    }
}
