<?php

defined('_JEXEC') or die;

require_once __DIR__.'/Embed.php';

echo \ClubUnio\WebsiteEmbeds\Embed::markup($params->get('url'), $params->get('height', 480),
    \Joomla\CMS\Factory::getApplication()->getLanguage()->getTag());
