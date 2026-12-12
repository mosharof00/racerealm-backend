<?php

namespace Modules\Settings\Http\Controllers;

use App\Http\Controllers\Controller;

class DeepLinkController extends Controller
{
    public function assetLinks()
    {
        return response()->json([
            [
                'relation' => ['delegate_permission/common.handle_all_urls'],
                'target' => [
                    'namespace' => 'android_app',
                    'package_name' => config('settings.deeplink.android.google_play_package_name'),
                    'sha256_cert_fingerprints' => [
                        config('settings.deeplink.android.google_play_cert_fingerprint'),
                    ],
                ],
            ],
        ]);
    }

    public function appleAppSiteAssociation()
    {
        return response()->json([
            'applinks' => [
                'apps' => [],
                'details' => [
                    [
                        'appID' => config('settings.deeplink.apple.app_id'),
                        'paths' => ['*'],
                    ],
                ],
            ],
        ]);
    }
}
