# UK Stove Sizing & Part J Calculator for Craft CMS

100% offline Craft CMS 4 & 5 plugin providing deterministic UK wood-burning stove kW heat-loss sizing, regional GBP installation cost bands (120 UK postcode areas), England Building Regulations Approved Document J hearth/clearance checks, and caller-rate wood-vs-gas/electric running-cost comparisons.

Maintained by [LogBurnerCost](https://logburnercost.co.uk/) (Known by One, LLC).

## Twig Usage

```twig
{# Render the self-contained interactive widget (zero external requests, zero credit links) #}
{{ craft.ukStoveSizing.render({ theme: 'paper', postcode: 'SW1A 1AA', volume: 70 }) }}

{# Or call deterministic helpers directly in Twig #}
{% set kw = craft.ukStoveSizing.recommendedKw(70, 'mid') %}
{% set cost = craft.ukStoveSizing.installCost('SW1A 1AA', 70, 'mid', 'existing-needs-liner', 'mid', false) %}
{% set partJ = craft.ukStoveSizing.partJ(5.0, 4.5, 150) %}
{% set fuel = craft.ukStoveSizing.fuelCosts(2700, 170, 7.97, 26.32) %}
```

## Disclaimer & Attribution

- Illustrative UK planning estimate only — not HETAS certification, Building Control sign-off, or a binding installer quote.
- Contains public sector information from UK Building Regulations Approved Document J (England, 2010 with 2013 & 2022 amendments), licensed under the [Open Government Licence v3.0](https://www.nationalarchives.gov.uk/doc/open-government-licence/version/3/).
- Zero Direct Stoves / Amazon product feed data, zero affiliate links, zero unsolicited frontend links.

## Documentation

- [LogBurnerCost UK Calculator](https://logburnercost.co.uk/)
- [UK Stove Sizing Guide](https://logburnercost.co.uk/what-size-log-burner-do-i-need)
- [Approved Document J Reference](https://logburnercost.co.uk/installers/building-regulations-part-j)
