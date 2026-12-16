<?php

declare(strict_types=1);

namespace logburnercost\ukstovesizing\twig;

use logburnercost\ukstovesizing\services\StoveSizingService;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

class StoveSizingTwigExtension extends AbstractExtension
{
    public function __construct(private StoveSizingService $service)
    {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('ukStoveKw', [$this->service, 'computeRecommendedKw']),
            new TwigFunction('ukStoveInstallCost', [$this->service, 'calculateInstallCost']),
            new TwigFunction('ukStovePartJ', [$this->service, 'checkPartJ']),
            new TwigFunction('ukStoveFuelCosts', [$this->service, 'compareFuelCosts']),
            new TwigFunction('ukStoveSizingWidget', [$this->service, 'renderWidget'], ['is_safe' => ['html']]),
        ];
    }
}
