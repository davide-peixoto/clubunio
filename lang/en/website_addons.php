<?php

return [
    'title'=>'Website add-ons for clubs',
    'lead'=>'Use these packages to display approved ClubUnio content such as training schedules, fixtures, results or sponsors on your club website. Only signed-in users can download the packages. Embedded content is public. Check publication rights before going live.',
    'prepare'=>'Ask ClubUnio support for the publication URL for your club. Specify the content and the exact HTTPS origin of the website and any separate preview site. Use the full URL with the 32-character publication ID in place of <ID>. The suffix /de or /en selects the language. No API key is required.',
    'download'=>'Download ZIP · :file',
    'wordpress'=>[
        'title'=>'WordPress · ClubUnio Embed 0.1.0',
        'steps'=>[
            'You need WordPress 6.3 or later, PHP 8.2 or later and permission to install plugins. Back up the website first.',
            'In the dashboard go to Plugins → Add New Plugin → Upload Plugin. Select the ZIP file, install it and activate ClubUnio Embed.',
            'Open the page in the block editor, add the ClubUnio block and paste the publication URL. Alternatively, use the shortcode below with your own ID.',
        ],
    ],
    'joomla'=>[
        'title'=>'Joomla · ClubUnio Embed 0.1.0',
        'steps'=>[
            'Back up the site. The module was tested on Joomla 5.4.12. As an administrator, open System → Install → Extensions and upload the ZIP package.',
            'Under Content → Site Modules, open the ClubUnio embed module. Enter the publication URL and the desired height.',
            'Choose a visible template position, assign the module to the relevant menu items, set its status to Published and save.',
        ],
    ],
    'typo3'=>[
        'title'=>'TYPO3 13.4 LTS · ClubUnio Embed 0.1.0 (beta)',
        'steps'=>[
            'Try the extension on a test site first. It requires PHP 8.2 or later in the 8.x series, TYPO3 13.4 and fluid_styled_content 13.4. Back up your files and database.',
            'Extract the ZIP into the local packages directory of your Composer project. Register that directory as a path repository for clubunio/website-embed and install the local package with Composer.',
            'Review and apply the two new tt_content fields in the database schema. Include the static TypoScript template “ClubUnio Embed” and clear the caches.',
            'Place the ClubUnio embed content element on the page, enter the URL and height, and check the preview.',
        ],
    ],
    'check'=>'Start with a height of 480 pixels. The range is 220 to 1600 pixels. Test on mobile and desktop. If nothing appears, check the URL, the approved domain and the iframe settings on the site. An HTTP 404 can indicate an invalid or revoked publication.',
    'remove'=>'Remove all blocks, modules or content elements before uninstalling. To stop direct access as well, ask ClubUnio support to revoke the publication.',
];
