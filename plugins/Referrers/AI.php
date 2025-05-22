<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\Referrers;

use Piwik\Cache;
use Piwik\Common;
use Piwik\Config;
use Piwik\Option;
use Piwik\Piwik;
use Piwik\SettingsPiwik;
use Piwik\Singleton;

/**
 * Contains methods to access search engine definition data.
 */
class AI extends Singleton
{
    public const OPTION_STORAGE_NAME = 'AIDefinitions';

    /** @var string location of definition file (relative to PIWIK_INCLUDE_PATH) */
    public const DEFINITION_FILE = '/vendor/matomo/searchengine-and-social-list/AI.yml';

    protected $definitionList = null;

    /**
     * Returns list of search engines by URL
     *
     * @return array  Array of ( URL => array( searchEngineName, keywordParameter, path, charset ) )
     */
    public function getDefinitions()
    {
        $cache = Cache::getEagerCache();
        $cacheId = 'AI-' . self::OPTION_STORAGE_NAME;

        if ($cache->contains($cacheId)) {
            $list = $cache->fetch($cacheId);
        } else {
            $list = $this->loadDefinitions();
            $cache->save($cacheId, $list);
        }

        return $list;
    }

    private function loadDefinitions()
    {
        if ($this->definitionList === null) {
            $referrerDefinitionSyncOpt = Config::getInstance()->General['enable_referrer_definition_syncs'];

            if ($referrerDefinitionSyncOpt == 1) {
                $this->loadRemoteDefinitions();
            } else {
                $this->loadLocalYmlData();
            }
        }

        Piwik::postEvent('Referrer.addAIUrls', array(&$this->definitionList));

        return $this->definitionList;
    }

    /**
     * Loads definitions sourced from remote yaml with a local fallback
     */
    private function loadRemoteDefinitions()
    {
        // Read first from the auto-updated list in database
        $list = Option::get(self::OPTION_STORAGE_NAME);

        if ($list && SettingsPiwik::isInternetEnabled()) {
            $this->definitionList = Common::safe_unserialize(base64_decode($list));
        } else {
            // Fallback to reading the bundled list
            $this->loadLocalYmlData();
            Option::set(self::OPTION_STORAGE_NAME, base64_encode(serialize($this->definitionList)));
        }
    }

    /**
     * Loads the definition data from the local definitions file
     */
    private function loadLocalYmlData()
    {
        $yml = file_get_contents(PIWIK_INCLUDE_PATH . self::DEFINITION_FILE);
        $this->definitionList = $this->loadYmlData($yml);
    }

    /**
     * Parses the given YML string and caches the resulting definitions
     *
     * @param string $yml
     * @return array
     */
    public function loadYmlData($yml)
    {
        $ais = \Spyc::YAMLLoadString($yml);

        $this->definitionList = $this->transformData($ais);

        return $this->definitionList;
    }

    protected function transformData($ais)
    {
        $urlToName = array();
        foreach ($ais as $name => $urls) {
            if (empty($urls) || !is_array($urls)) {
                continue;
            }

            foreach ($urls as $url) {
                $urlToName[$url] = $name;
            }
        }
        return $urlToName;
    }

    /**
     * Returns true if a URL belongs to an AI, false if otherwise.
     *
     * @param string $url The URL to check.
     * @param string|bool $aiName The name of the AI to check for, or false to check for any.
     * @return bool
     */
    public function isAIUrl($url, $aiName = false)
    {
        foreach ($this->getDefinitions() as $domain => $name) {
            if (preg_match('/(^|[\.\/])' . $domain . '([\.\/]|$)/', $url) && ($aiName === false || $name == $aiName)) {
                return true;
            }
        }

        return false;
    }


    /**
     * Gets AI name from URL.
     *
     * @param string $url
     * @return string
     */
    public function getAIFromDomain($url)
    {
        foreach ($this->getDefinitions() as $domain => $name) {
            if (preg_match('/(^|[\.\/])' . $domain . '([\.\/]|$)/', $url)) {
                return $name;
            }
        }

        return Piwik::translate('General_Unknown');
    }

    /**
     * Returns the main url of the AI the given url matches
     *
     * @param string  $url
     *
     * @return string
     */
    public function getMainUrl($url)
    {
        $ai  = $this->getAIFromDomain($url);
        foreach ($this->getDefinitions() as $domain => $name) {
            if ($name == $ai) {
                return $domain;
            }
        }
        return $url;
    }

    /**
     * Returns the main url of the given AI
     *
     * @param string  $ai
     *
     * @return string
     */
    public function getMainUrlFromName($ai)
    {
        foreach ($this->getDefinitions() as $domain => $name) {
            if ($name == $ai) {
                return $domain;
            }
        }
        return null;
    }


    /**
     * Return AI logo path by URL
     *
     * @param string $domain
     * @return string path
     * @see plugins/Morpheus/icons/dist/ais/
     */
    public function getLogoFromUrl($domain)
    {
        $ai = $this->getAIFromDomain($domain);
        $ais = $this->getDefinitions();

        $filePattern = 'plugins/Morpheus/icons/dist/ai/%s.png';

        $aiDomains = array_keys($ais, $ai);
        foreach ($aiDomains as $domain) {
            if (file_exists(PIWIK_INCLUDE_PATH . '/' . sprintf($filePattern, $domain))) {
                return sprintf($filePattern, $domain);
            }
        }

        return sprintf($filePattern, 'xx');
    }
}
