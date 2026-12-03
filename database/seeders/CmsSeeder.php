<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Cms\Audience;
use App\Enums\Cms\CategoryScope;
use App\Enums\Cms\MenuLinkType;
use App\Enums\Cms\MenuLocation;
use App\Models\Cms\Category;
use App\Models\Cms\Faq;
use App\Models\Cms\Menu;
use App\Models\Cms\MenuItem;
use App\Models\Cms\Notice;
use Illuminate\Database\Seeder;

/**
 * Starter website content written for SathiConnect (no copied text).
 * Idempotent: only fills empty tables/menus, never overwrites staff edits.
 */
final class CmsSeeder extends Seeder
{
    public function run(): void
    {
        $this->menus();
        $this->faqs();

        if (Notice::query()->withTrashed()->doesntExist()) {
            (new Notice)->forceFill([
                'title' => 'Welcome to SathiConnect',
                'slug' => 'welcome-to-sathiconnect',
                'body' => '<p>Meet people for walks, hikes, trips and shared rides. Verify your identity once from your dashboard to start hosting and joining.</p>',
                'audience' => Audience::All,
                'is_pinned' => true,
                'is_active' => true,
            ])->save();
        }
    }

    private function menus(): void
    {
        $defaults = [
            MenuLocation::Header->value => ['Main navigation', [
                ['Explore', '/app/explore'], ['Rides', '/app/rides'], ['About', '/about'], ['Safety', '/safety'], ['Blog', '/blog'], ['Gallery', '/gallery'], ['Contact', '/contact'],
            ]],
            MenuLocation::Footer->value => ['Footer', [
                ['About', '/about'], ['Safety', '/safety'], ['FAQs', '/faqs'], ['Blog', '/blog'], ['News', '/news'], ['Gallery', '/gallery'], ['Notices', '/notices'], ['Contact', '/contact'],
            ]],
            MenuLocation::FooterLegal->value => ['Legal', [
                ['Privacy', '/privacy'], ['Terms', '/terms'],
            ]],
        ];

        foreach ($defaults as $location => [$name, $items]) {
            if (Menu::query()->where('location', $location)->exists()) {
                continue;
            }
            $menu = new Menu;
            $menu->forceFill(['location' => $location, 'name' => $name, 'is_active' => true])->save();
            foreach ($items as $i => [$label, $url]) {
                (new MenuItem)->forceFill(['menu_id' => $menu->id, 'label' => $label, 'link_type' => MenuLinkType::Internal, 'url' => $url, 'position' => $i])->save();
            }
        }
    }

    private function faqs(): void
    {
        if (Faq::query()->withTrashed()->exists()) {
            return;
        }

        $groups = [
            ['Getting started', 'getting-started', [
                ['What is SathiConnect?', 'A community platform for finding companions for local activities — morning walks, runs, cycling, hikes and trips — and for sharing rides along the same route.'],
                ['Why do I need to verify my identity?', 'Anyone can browse, but hosting, joining, connecting, messaging and ride sharing need a staff-approved identity verification. It keeps the community accountable and safer for everyone.'],
                ['Which documents are accepted?', 'Citizenship certificate, national ID, passport or driving licence, together with a selfie. Documents are encrypted and only reviewed by authorised staff.'],
            ]],
            ['Safety & privacy', 'safety-privacy', [
                ['Is my exact location shared?', 'No. Activities and rides use public meeting points only. The optional “Near me” feature uses your browser location once, on your device, and never sends or stores your coordinates.'],
                ['How do I report or block someone?', 'Open their profile or the activity and choose Report or Block. Blocking takes effect immediately; reports are reviewed by moderators.'],
                ['Can staff read my messages?', 'No. Staff have no general access to conversations; a moderator only sees a specific message after someone reports it.'],
            ]],
        ];

        foreach ($groups as $position => [$name, $slug, $items]) {
            $category = new Category;
            $category->forceFill(['scope' => CategoryScope::Faq, 'name' => $name, 'slug' => $slug, 'position' => $position, 'is_active' => true])->save();
            foreach ($items as $i => [$question, $answer]) {
                (new Faq)->forceFill(['category_id' => $category->id, 'question' => $question, 'answer' => '<p>'.e($answer).'</p>', 'position' => $i, 'is_active' => true])->save();
            }
        }
    }
}
