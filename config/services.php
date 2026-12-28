<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | Stores credentials for third party services such as Mailgun, Postmark, AWS and
    | more. This is the de facto, conventional location for packages to locate the
    | various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
     * Discord webhook that receives a "new patch" announcement when the watcher
     * detects a fresh PoE2 version. Leave empty to disable (e.g. locally).
     */
    'discord' => [
        'patch_webhook' => env('DISCORD_PATCH_WEBHOOK', ''),
    ],

    /*
     * GitHub Actions workflows the extraction service starts: one validates its commit
     * with a staged release, the other sends the service back to the commit the site
     * runs. Token: a fine-grained PAT scoped to this repo with Actions read/write
     * only. Leave the token empty to disable (e.g. locally).
     */
    'github' => [
        'token' => env('GITHUB_DISPATCH_TOKEN', ''),
        'repository' => env('GITHUB_REPOSITORY', ''),
        'workflow' => env('GITHUB_DATA_WORKFLOW', 'data-contract.yml'),
        'return_workflow' => 'return-extraction.yml',
        'ref' => env('GITHUB_DISPATCH_REF', 'main'),
    ],

    /*
     * Coolify's API, which the web app asks to restart it with new game data. Token: one
     * limited to this application and to deploying. Leave it empty to disable.
     */
    'coolify' => [
        'url' => env('COOLIFY_API_URL', 'http://coolify:8080'),
        'token' => env('COOLIFY_DEPLOY_TOKEN', ''),
        'application' => env('COOLIFY_APPLICATION_UUID', ''),
    ],

];
