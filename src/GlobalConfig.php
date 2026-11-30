<?php

/**
 *
 * @package OpenEMR
 * @link    https://www.open-emr.org
 *
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2022-2025 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

 namespace OpenEMR\Modules\Dorn;

use OpenEMR\Services\Globals\GlobalSetting;

class GlobalConfig
{
    public const CONFIG_OPTION_API_URL = 'oe_dorn_api_url';
    public const CONFIG_OPTION_ENVIRONMENT = 'oe_dorn_config_environment';

    public const CONFIG_ENABLE_MENU = "oe_dorn_config_add_menu_button";

    /**
     * ZITADEL instance (issuer) and ClaimRev project (the token audience) per environment.
     * Production uses the production instance; Staging and Development use the staging
     * instance, which is the one the development DORN API accepts.
     */
    public const ZITADEL = [
        'P' => ['authority' => 'https://auth.claimrev.com', 'projectId' => '394259562464542723'],
        'S' => ['authority' => 'https://auth-staging.claimrev.com', 'projectId' => '394262572515196931'],
        'D' => ['authority' => 'https://auth-staging.claimrev.com', 'projectId' => '394262572515196931'],
    ];

    /**
     * The DORN API (ClaimRev's lab proxy) each ClaimRev environment uses when the API URL global is
     * blank. Staging has no proxy of its own, so it uses development's, like its ZITADEL instance.
     */
    public const DEFAULT_API_SERVER = [
        'P' => 'https://labs-claimrev-com-36l5lnbana-uc.a.run.app',
        'S' => 'https://dornapi-urogaksyea-uc.a.run.app',
        'D' => 'https://dornapi-urogaksyea-uc.a.run.app',
    ];

    public function __construct(private array $globalsArray)
    {
    }

    /**
     * Returns true if all of the settings have been configured.  Otherwise it returns false.
     *
     * @return bool
     */
    public function isConfigured()
    {
        // $keys = [self::CONFIG_OPTION_TEXT, self::CONFIG_OPTION_ENCRYPTED];
        // foreach ($keys as $key) {
        //     $value = $this->getGlobalSetting($key);
        //     if (empty($value)) {
        //         return false;
        //     }
        // }
        return true;
    }

    /** P, S or D; anything else is treated as production. */
    public function getEnvironment(): string
    {
        $environment = strtoupper(trim((string) $this->getGlobalSetting(self::CONFIG_OPTION_ENVIRONMENT)));
        return array_key_exists($environment, self::ZITADEL) ? $environment : 'P';
    }

    public function getZitadelAuthority(): string
    {
        return self::ZITADEL[$this->getEnvironment()]['authority'];
    }

    public function getZitadelProjectId(): string
    {
        return self::ZITADEL[$this->getEnvironment()]['projectId'];
    }

    /** The API URL global when one is set (an override), otherwise the ClaimRev environment's default. */
    public function getApiServer(): string
    {
        $override = trim((string) $this->getGlobalSetting(self::CONFIG_OPTION_API_URL));
        if ($override !== '') {
            return rtrim($override, '/');
        }
        return self::DEFAULT_API_SERVER[$this->getEnvironment()];
    }

    public function getGlobalSetting($settingKey)
    {
        return $this->globalsArray[$settingKey] ?? null;
    }

    public function getGlobalSettingSectionConfiguration()
    {
        $settings = [
            self::CONFIG_OPTION_ENVIRONMENT => [
                'title' => 'ClaimRev Environment (P=Production, S=Staging, D=Development)'
                ,'description' => 'The ClaimRev system you connect to. P is ClaimRev production, which practices use even while their DORN account is still on DORN test (UAT): ClaimRev sets the DORN environment for each account, and the DORN Connectivity and Setup tabs show it. Sign-in uses the ZITADEL key on the DORN Setup tab, which must come from the same ClaimRev environment.'
                ,'type' => GlobalSetting::DATA_TYPE_TEXT
                ,'default' => 'P'
            ],
            self::CONFIG_OPTION_API_URL => [
                'title' => 'API URL (optional)'
                ,'description' => 'Optional. Leave blank to use the DORN API of the ClaimRev environment above. Set it only to point the module at a different DORN API.'
                ,'type' => GlobalSetting::DATA_TYPE_TEXT
                ,'default' => ''
            ]
            ,self::CONFIG_ENABLE_MENU => [
                'title' => 'Add module menu item'
                ,'description' => 'Adding a menu item to the system (requires logging out and logging in again)'
                ,'type' => GlobalSetting::DATA_TYPE_BOOL
                ,'default' => ''
            ]
        ];//
        return $settings;
    }
}
