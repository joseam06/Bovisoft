<?php

namespace Tests\Feature;

use Tests\FincasTestCase;

final class PwaTest extends FincasTestCase
{
    public function test_installation_metadata_and_public_icons_do_not_change_authentication_or_private_cache_rules(): void
    {
        $this->withoutVite();
        $this->get('/')->assertOk()->assertSee('href="/manifest.webmanifest"',false)->assertSee('data-pwa-install',false);
        $this->get('/login')->assertOk()->assertSee('href="/manifest.webmanifest"',false)->assertHeader('Cache-Control','no-store, private');
        $this->get('/offline-shell')->assertOk()->assertSee('href="/manifest.webmanifest"',false)->assertDontSee('name="csrf-token"',false);
        $manifest=json_decode(file_get_contents(public_path('manifest.webmanifest')),true,flags:JSON_THROW_ON_ERROR);
        $this->assertSame('/',$manifest['id']);
        $this->assertSame('/',$manifest['scope']);
        $this->assertSame('standalone',$manifest['display']);
        $this->assertSame('#ffffff',$manifest['background_color']);
        $this->assertSame('#991b1b',$manifest['theme_color']);
        $this->assertSame('/dashboard?source=pwa',$manifest['start_url']);
        $assets=$this->getJson('/offline/asset-manifest')->assertOk()->json('urls');
        $this->assertContains('/manifest.webmanifest',$assets);
        foreach ($manifest['icons'] as $icon) {
            $this->assertContains($icon['src'],$assets);
            [$width,$height]=getimagesize(public_path(ltrim($icon['src'],'/')));
            $this->assertSame($width.'x'.$height,$icon['sizes']);
            $this->assertContains($icon['purpose'],['any','maskable']);
        }
        $this->assertContains('/images/pwa/apple-touch-icon.png',$assets);
        $this->assertNotContains('/login',$assets);
        $this->assertNotContains('/dashboard',$assets);
    }
}
