<?php

declare(strict_types=1);

namespace logburnercost\ukstovesizing\variables;

use logburnercost\ukstovesizing\Plugin;
use logburnercost\ukstovesizing\services\StoveSizingService;
use Twig\Markup;

class StoveSizingVariable
{
    private StoveSizingService $service;

    public function __construct(?StoveSizingService $service = null)
    {
        $this->service = $service ?? (Plugin::$plugin ? Plugin::$plugin->getStoveSizing() : new StoveSizingService());
    }

    public function recommendedKw(float $roomVolumeM3, string $insulation = 'mid'): array
    {
        return $this->service->computeRecommendedKw($roomVolumeM3, $insulation);
    }

    public function installCost(
        string $postcode = 'B1 1AA',
        float $roomVolumeM3 = 42.0,
        string $insulation = 'mid',
        string $chimneyStatus = 'existing-needs-liner',
        string $stoveTier = 'mid',
        bool $multifuel = false
    ): array {
        return $this->service->calculateInstallCost($postcode, $roomVolumeM3, $insulation, $chimneyStatus, $stoveTier, $multifuel);
    }

    public function partJ(float $ratedOutputKw = 5.0, float $airPermeability = 6.0, int $flueDiameterMm = 150): array
    {
        return $this->service->checkPartJ($ratedOutputKw, $airPermeability, $flueDiameterMm);
    }

    public function fuelCosts(
        float $annualUsefulKwh = 2700.0,
        float $woodGbpPerM3 = 170.0,
        float $gasPencePerKwh = 7.97,
        float $electricPencePerKwh = 26.32
    ): array {
        return $this->service->compareFuelCosts($annualUsefulKwh, $woodGbpPerM3, $gasPencePerKwh, $electricPencePerKwh);
    }

    public function render(array $options = []): Markup|string
    {
        $html = $this->service->renderWidget($options);
        return class_exists(Markup::class) ? new Markup($html, 'UTF-8') : $html;
    }
}
