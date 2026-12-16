<?php

declare(strict_types=1);

namespace logburnercost\ukstovesizing;

use Craft;
use craft\base\Plugin as BasePlugin;
use craft\web\twig\variables\CraftVariable;
use logburnercost\ukstovesizing\services\StoveSizingService;
use logburnercost\ukstovesizing\twig\StoveSizingTwigExtension;
use logburnercost\ukstovesizing\variables\StoveSizingVariable;
use yii\base\Event;

class Plugin extends BasePlugin
{
    public string $schemaVersion = '1.0.0';
    public bool $hasCpSettings = false;
    public bool $hasCpSection = false;

    public static ?self $plugin = null;

    public function init(): void
    {
        parent::init();
        self::$plugin = $this;

        $this->setComponents([
            'stoveSizing' => StoveSizingService::class,
        ]);

        Event::on(
            CraftVariable::class,
            CraftVariable::EVENT_INIT,
            static function (Event $event): void {
                /** @var CraftVariable $variable */
                $variable = $event->sender;
                $variable->set('ukStoveSizing', StoveSizingVariable::class);
            }
        );

        if (Craft::$app->getRequest()->getIsSiteRequest()) {
            Craft::$app->getView()->registerTwigExtension(new StoveSizingTwigExtension($this->getStoveSizing()));
        }
    }

    public function getStoveSizing(): StoveSizingService
    {
        /** @var StoveSizingService $service */
        $service = $this->get('stoveSizing');
        return $service;
    }
}
