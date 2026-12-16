<?php

namespace Tests\Feature;

use App\Mail\ArticleInvitation;
use App\Models\Article;
use App\Models\Group;
use App\Models\User;
use App\Services\ArticleContent;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;

class ArticleShareTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->groups()->attach(Group::where('slug', Group::ADMIN)->firstOrFail());

        return $user;
    }

    private function shareable(): Article
    {
        return Article::factory()->create(['shared' => true, 'external_sharing' => true]);
    }

    private function invite(Article $article, string $duration = '1h', string $email = 'client@example.org'): string
    {
        $this->post(route('knowledge.shares.store', $article), compact('email', 'duration'))
            ->assertRedirect(route('knowledge.show', $article))->assertSessionHasNoErrors();

        return Mail::sent(ArticleInvitation::class)->last()->link;
    }

    public function test_external_links_never_expose_the_article_support_form(): void
    {
        Mail::fake();
        $article = Article::factory()->create(['shared' => true, 'external_sharing' => true]);
        $this->actingAs($this->admin());
        $link = $this->invite($article);
        $this->get($link)->assertOk()->assertDontSee('id="article-support"', false)->assertDontSee('name="request_token"', false);
    }

    public function test_invitations_use_the_project_sender_and_reply_address(): void
    {
        $sent = Mail::mailer('array')->to('client@example.org')->send(
            new ArticleInvitation('Guide', 'author@example.org', 'https://example.org/guide', null)
        );
        $message = $sent->getOriginalMessage();

        $this->assertSame('tools@socrate.paris', $message->getFrom()[0]->getAddress());
        $this->assertSame('Groupe Socrate', $message->getFrom()[0]->getName());
        $this->assertSame('it@agencesocrate.com', $message->getReplyTo()[0]->getAddress());
    }

    #[TestWith([null, null])]
    #[TestWith([false, true])]
    #[TestWith([null, false])]
    public function test_admin_can_share_published_articles_even_when_readers_cannot(?bool $articleRule, ?bool $parentRule): void
    {
        Mail::fake();
        $admin = $this->admin();
        $folder = Article::factory()->create(['shared' => true, 'children_external_sharing' => $parentRule]);
        $article = Article::factory()->create(['shared' => true, 'parent_id' => $folder->id, 'external_sharing' => $articleRule]);
        $page = $this->actingAs($admin)->get(route('knowledge.show', $article))->assertOk()
            ->assertSeeInOrder(['id="share-title-admin"', 'id="share-button" aria-haspopup="dialog"', 'Ajouter un lien'], false)
            ->assertDontSeeText('Historique de la fiche')
            ->assertDontSeeText('Aucun lien actif');
        $this->assertSame(1, substr_count($page->getContent(), 'id="share-button"'));
        $link = $this->invite($article);
        $this->actingAsGuest()->get($link)->assertOk()->assertSeeText($article->title)
            ->assertSee('data-view-url="'.parse_url($link, PHP_URL_PATH).'/consultation"', false)->assertSee('recordView');
        $this->post($link.'/consultation')->assertNoContent();

        $admin->groups()->detach(Group::where('slug', Group::ADMIN)->firstOrFail());
        $this->get($link)->assertNotFound();
        $this->actingAs($admin)->get(route('knowledge.show', $article))->assertOk()
            ->assertSee('id="share-button" disabled', false);
        $this->post(route('knowledge.shares.store', $article))->assertForbidden();
    }

    public function test_admin_can_share_the_published_version_from_the_editor_without_publishing_the_draft(): void
    {
        Mail::fake();
        $article = Article::factory()->create(['shared' => true, 'external_sharing' => false, 'title' => 'Guide publié']);
        $draft = $this->actingAs($this->admin())->putJson(route('knowledge.update', $article), [
            'intent' => 'draft', 'title' => 'Révision privée', 'version' => 1,
        ])->assertOk()->json();
        $url = route('knowledge.shares.store', $article);
        $this->get($draft['url'])->assertOk()->assertSeeInOrder([
            'id="draft-info"', 'Version publiée', 'id="share-button" aria-haspopup="dialog"', 'Partager',
            'id="article-options"', '</form>', 'id="share-dialog"', 'Partager la version publiée',
            'action="'.$url.'"', 'id="share-email"',
        ], false);
        $this->postJson($url, ['email' => 'incorrect', 'duration' => '1d'])->assertJsonValidationErrors('email');
        $this->postJson($url, ['email' => 'client@example.org', 'duration' => '1d'])
            ->assertCreated()->assertJsonPath('message', 'Lien envoyé à client@example.org.');

        $invitation = Mail::sent(ArticleInvitation::class)->sole();
        $this->assertSame('Guide publié', $invitation->articleTitle);
        $this->get($draft['url'])->assertOk()->assertSee('Révision privée');
        $this->actingAsGuest()->get($invitation->link)->assertOk()->assertSeeText('Guide publié')->assertDontSee('Révision privée');
    }

    public function test_share_dialog_is_unavailable_for_new_and_private_articles(): void
    {
        $admin = $this->admin();
        $private = Article::factory()->create(['user_id' => $admin->id, 'shared' => false]);
        $this->actingAs($admin)->get(route('knowledge.create', ['shared' => 1]))->assertOk()
            ->assertSeeText('Le bouton Partager sera disponible après la première publication.')
            ->assertDontSee('id="share-button"', false)->assertDontSee('id="share-dialog"', false);
        $this->get(route('knowledge.edit', $private))->assertOk()
            ->assertDontSee('id="share-button"', false)->assertDontSee('id="share-dialog"', false);
    }

    public function test_admin_controls_parent_and_child_rules_independently_and_existing_links_follow_the_tree(): void
    {
        Mail::fake();
        $root = Article::factory()->create(['shared' => true]);
        $child = Article::factory()->create(['shared' => true, 'parent_id' => $root->id]);
        $leaf = Article::factory()->create(['shared' => true, 'parent_id' => $child->id]);
        $reader = User::factory()->create();
        $admin = $this->admin();
        $settings = route('knowledge.update', $root);
        $rules = ['external_sharing' => 'deny', 'children_external_sharing' => 'allow'];
        $this->actingAs($reader)->get(route('knowledge.show', $leaf))->assertOk()
            ->assertSee('id="share-button" disabled', false)->assertSeeText('Partager')
            ->assertSeeText('Le partage externe est désactivé pour cette fiche.')->assertDontSee('id="share-dialog"', false);
        $this->post(route('knowledge.shares.store', $leaf))->assertForbidden();
        $this->put($settings, $rules)->assertForbidden();
        $this->actingAs($admin)->get(route('knowledge.settings'))->assertOk()->assertDontSee('name="external_sharing"', false);
        $this->get(route('knowledge.edit', $root))->assertOk()->assertSeeText('Partage externe par e-mail')
            ->assertSeeText('Les administrateurs peuvent toujours partager les fiches publiées.')
            ->assertSeeText('Autoriser les lecteurs à partager les sous-articles');
        $this->put($settings, $rules + ['version' => 1, 'title' => $root->title])->assertSessionHasNoErrors();
        $this->actingAs($reader)->post(route('knowledge.shares.store', $root))->assertForbidden();
        $this->get(route('knowledge.show', $leaf))->assertOk()->assertSeeText('Partager');
        $link = $this->invite($leaf);
        $this->actingAsGuest()->get($link)->assertOk();
        $this->actingAs($admin)->put($settings, [
            'version' => 2, 'title' => $root->title, 'external_sharing' => 'allow', 'children_external_sharing' => 'deny',
        ])
            ->assertSessionHasNoErrors();
        $this->actingAsGuest()->get($link)->assertNotFound();
        $this->actingAs($admin)->put(route('knowledge.update', $child), [
            'version' => 1, 'title' => $child->title,
            'external_sharing' => 'allow', 'children_external_sharing' => 'inherit',
        ])->assertSessionHasNoErrors();
        $this->actingAsGuest()->get($link)->assertOk();
        $this->actingAs($admin)->patch(route('knowledge.reorder', $leaf), [
            'placement' => 'inside', 'target_id' => $root->id,
        ])->assertNoContent();
        $this->actingAsGuest()->get($link)->assertNotFound();
    }

    #[TestWith(['1h', 1])]
    #[TestWith(['1d', 24])]
    #[TestWith(['7d', 168])]
    #[TestWith(['15d', 360])]
    #[TestWith(['never', null])]
    public function test_unique_link_delivered_by_mail_exposes_only_the_article_until_expiry(string $duration, ?int $hours): void
    {
        $this->freezeSecond();
        Mail::fake();
        $article = $this->shareable();
        $child = Article::factory()->create(['shared' => true, 'parent_id' => $article->id]);
        $this->actingAs(User::factory()->create());
        $link = $this->invite($article, $duration);
        Mail::assertSent(ArticleInvitation::class, fn (ArticleInvitation $mail): bool => $mail->hasTo('client@example.org'));
        Mail::sent(ArticleInvitation::class)->first()->assertSeeInHtml($link)->assertSeeInHtml($article->title);
        $this->assertTrue(Str::isUuid(basename($link)));
        $this->assertDatabaseMissing('article_shares', ['token_hash' => basename($link)]);
        $this->actingAsGuest()->get($link)->assertOk()->assertSeeText($article->title)
            ->assertSeeText($article->body)->assertDontSeeText($child->title)->assertDontSeeText('Modifier')
            ->assertSeeText('Cette documentation est la propriété du Groupe Socrate. Toute diffusion non autorisée est interdite.')
            ->assertSeeTextInOrder(['GROUPE SOCRATE', '91 AVENUE KLEBER, 75016 PARIS', 'SIRET 933 527 020 00012'])
            ->assertDontSeeText(['SASU au capital de', 'RCS Paris', 'SIREN', 'TVA intracommunautaire', 'EUID'])
            ->assertDontSeeText('52 rue Montmartre')
            ->assertDontSee('client@example.org')->assertHeader('Referrer-Policy', 'no-referrer');
        $this->travel($hours ?? 8760)->hours();
        if ($hours === null) {
            $this->get($link)->assertOk();
        } else {
            $this->get($link)->assertNotFound();
            $this->post($link.'/consultation')->assertNotFound();
            $this->travel(-1)->seconds();
            $this->get($link)->assertOk();
        }
    }

    public function test_views_are_counted_per_link_and_only_sender_and_admin_have_history_and_revocation(): void
    {
        Mail::fake();
        $this->freezeSecond();
        $article = $this->shareable();
        $reader = User::factory()->create();
        $other = User::factory()->create();
        $admin = $this->admin();
        $this->actingAs($reader);
        $first = $this->invite($article);
        $second = $this->invite($article, 'never', 'other@example.org');
        $this->assertNotSame($first, $second);
        $id = DB::table('article_shares')->min('id');
        $firstPath = parse_url($first, PHP_URL_PATH).'/consultation';
        $this->actingAsGuest()->get($first)->assertOk()->assertSee($firstPath, false);
        $this->assertDatabaseHas('article_shares', ['id' => $id, 'views' => 0]);
        $start = now();
        $this->post($firstPath)->assertNoContent();
        $this->travel(5)->minutes();
        $this->post($firstPath)->assertNoContent();
        $this->assertDatabaseHas('article_shares', ['id' => $id, 'views' => 2, 'first_viewed_at' => $start, 'last_viewed_at' => now()]);
        $this->assertDatabaseHas('article_shares', ['recipient_email' => 'other@example.org', 'views' => 0]);
        $revoke = route('knowledge.shares.destroy', [$article, $id]);
        $this->actingAs($other)->get(route('knowledge.show', $article))->assertDontSee('client@example.org');
        $this->get(route('knowledge.settings'))->assertDontSee('client@example.org');
        $this->delete($revoke)->assertNotFound();
        $this->actingAs($reader)->get(route('knowledge.show', $article))->assertDontSee('client@example.org');
        $this->get(route('knowledge.settings'))->assertSeeText('Mes partages')->assertSeeText('client@example.org')
            ->assertSeeText('2 consultations')->assertDontSeeText('Autorisations de partage externe');
        $this->actingAs($admin)->get(route('knowledge.settings'))->assertOk()
            ->assertSeeText($reader->email)->assertSeeText('client@example.org')->assertSeeText('2 consultations')
            ->assertSeeText('0 consultation')->assertDontSee(basename($first));
        $this->delete($revoke)->assertRedirect(route('knowledge.settings'));
        $this->actingAsGuest()->get($first)->assertNotFound();
        $this->post($firstPath)->assertNotFound();
        $this->get($second)->assertOk();
        $this->actingAs($reader)->delete(route('knowledge.shares.destroy', [$article, DB::table('article_shares')->max('id')]))->assertRedirect();
        $this->actingAsGuest()->get($second)->assertNotFound();
    }

    public function test_each_view_is_listed_even_in_the_same_second_and_remains_visible_after_revocation(): void
    {
        Mail::fake();
        $this->freezeSecond();
        $article = $this->shareable();
        $admin = $this->admin();
        $this->actingAs($admin);
        $link = $this->invite($article, 'never');
        $id = DB::table('article_shares')->sole()->id;
        $this->actingAsGuest();
        $times = [];
        foreach ([1, 7, 0, 3] as $seconds) {
            $this->travel($seconds)->seconds();
            $this->post($link.'/consultation')->assertNoContent();
            $times[] = now()->timezone('Europe/Paris')->format('d/m/Y à H:i:s');
        }

        $this->assertDatabaseCount('article_share_views', 4);
        $show = route('knowledge.show', $article);
        $this->actingAs($admin)->get($show)->assertOk()
            ->assertSee('class="badge bg-success-subtle text-success-emphasis border border-success-subtle mt-1">1 lien actif', false)
            ->assertSee('class="badge bg-success-subtle text-success-emphasis border border-success-subtle">Actif', false)
            ->assertSeeTextInOrder(['4 consultations', ...array_reverse($times)])
            ->assertDontSeeText('Première le')->assertDontSeeText('Dernière le')
            ->assertDontSeeText('sans horodatage disponible');

        $this->delete(route('knowledge.shares.destroy', [$article, $id]))->assertRedirect();
        $this->post($link.'/consultation')->assertNotFound();
        $this->assertDatabaseCount('article_share_views', 4);
        foreach ([$show, route('knowledge.settings')] as $url) {
            $this->get($url)->assertOk()->assertSeeTextInOrder(['Révoqué', '4 consultations', ...array_reverse($times)]);
        }
    }

    public function test_revoked_link_attempts_are_listed_separately_without_serving_the_article(): void
    {
        Mail::fake();
        $this->freezeSecond();
        $article = $this->shareable();
        $admin = $this->admin();
        $this->actingAs($admin);
        $link = $this->invite($article, 'never');
        $id = DB::table('article_shares')->sole()->id;
        $this->post($link.'/consultation')->assertNoContent();
        $viewedAt = now();
        $this->delete(route('knowledge.shares.destroy', [$article, $id]))->assertRedirect();

        $this->actingAsGuest()->head($link)->assertNotFound();
        $this->get($link, ['Sec-Purpose' => 'prefetch'])->assertNotFound();
        $this->get($link.'/images/'.Str::uuid())->assertNotFound();
        $this->post($link.'/consultation')->assertNotFound();
        $this->assertDatabaseCount('article_share_views', 1);
        $this->get($link)->assertNotFound()->assertDontSeeText($article->title);
        $this->travel(5)->seconds();
        $this->get($link)->assertNotFound()->assertDontSeeText($article->title);

        $this->assertDatabaseCount('article_share_views', 3);
        $this->assertDatabaseHas('article_shares', ['id' => $id, 'views' => 1, 'last_viewed_at' => $viewedAt]);
        $this->assertDatabaseHas('article_share_views', ['article_share_id' => $id, 'revoked' => true, 'viewed_at' => now()]);
        $this->actingAs($admin);
        foreach ([route('knowledge.show', $article), route('knowledge.settings')] as $url) {
            $this->get($url)->assertOk()->assertSeeTextInOrder([
                '1 consultation', $viewedAt->copy()->timezone('Europe/Paris')->format('d/m/Y à H:i:s'),
                '2 tentatives après révocation', now()->timezone('Europe/Paris')->format('d/m/Y à H:i:s'),
                $viewedAt->copy()->timezone('Europe/Paris')->format('d/m/Y à H:i:s'),
            ])->assertSeeInOrder([
                'alert alert-secondary', 'Envoyé le', 'Révoqué le',
                '1 consultation', 'Consultations en heure de Paris',
                'alert alert-danger', '2 tentatives après révocation', 'Tentatives refusées en heure de Paris',
            ], false)->assertDontSee('alert alert-success p-2 mb-0', false)
                ->assertDontSeeText('Accès refusé · lien révoqué')->assertDontSeeText('sans horodatage disponible');
        }
    }

    public function test_only_an_admin_can_delete_a_revoked_share_and_its_own_history(): void
    {
        Mail::fake();
        $reader = User::factory()->create();
        $admin = $this->admin();
        $article = $this->shareable();
        $show = route('knowledge.show', $article);
        $this->actingAs($reader);
        $link = $this->invite($article, 'never');
        $id = DB::table('article_shares')->sole()->id;
        $purge = route('knowledge.shares.purge', [$article, $id]);
        $this->post($link.'/consultation')->assertNoContent();
        $other = $this->invite($article, 'never', 'other@example.org');
        $this->post($other.'/consultation')->assertNoContent();

        $this->actingAs($admin)->get($show)->assertDontSee($purge);
        $this->delete($purge)->assertNotFound();
        $this->actingAs($reader)->delete(route('knowledge.shares.destroy', [$article, $id]))->assertRedirect();
        $this->get(route('knowledge.settings'))->assertSeeText('Révoqué')->assertDontSee($purge);
        $this->delete($purge)->assertForbidden();
        $this->actingAsGuest()->delete($purge)->assertRedirect();
        $this->get($link)->assertNotFound();
        $this->actingAs($admin)->delete(route('knowledge.shares.purge', [$this->shareable(), $id]))->assertNotFound();
        $this->get(route('knowledge.settings'))->assertSee($purge);
        $this->get($show)->assertSee($purge)->assertSeeText('1 tentative après révocation');
        $this->delete($purge, ['from_article' => 1])->assertRedirect($show);
        $this->get($show)->assertDontSeeText('client@example.org')->assertSeeText('other@example.org');
        $this->assertDatabaseMissing('article_shares', ['id' => $id]);
        $this->assertDatabaseMissing('article_share_views', ['article_share_id' => $id]);
        $this->actingAsGuest()->get($link)->assertNotFound();
        $this->get($other)->assertOk();
        $this->assertDatabaseCount('article_share_views', 1);
    }

    public function test_older_views_without_a_timestamp_are_counted_separately(): void
    {
        Mail::fake();
        $article = $this->shareable();
        $this->actingAs($this->admin());
        $link = $this->invite($article, 'never');
        DB::table('article_shares')->update(['views' => 2]);
        $this->post($link.'/consultation')->assertNoContent();
        $this->get(route('knowledge.show', $article))->assertOk()
            ->assertSeeText('3 consultations')->assertSeeText('2 consultations sans horodatage disponible');
    }

    public function test_admin_sees_all_links_by_default_and_can_filter_active_links_on_each_article(): void
    {
        Mail::fake();
        $this->freezeSecond();
        $admin = $this->admin();
        $reader = User::factory()->create();
        $article = $this->shareable();
        $other = $this->shareable();
        $show = route('knowledge.show', $article);
        $this->actingAs($reader);
        $link = $this->invite($article, 'never');
        $id = DB::table('article_shares')->sole()->id;
        $this->invite($article, '1h', 'expired@example.org');
        $this->invite($other, 'never', 'another@example.org');
        $this->travel(2)->hours();

        $this->get($show)->assertDontSee('client@example.org')->assertDontSeeText('1 lien actif')
            ->assertDontSee('aria-labelledby="share-title-admin"', false);
        $this->actingAs($admin)->get($show)->assertOk()->assertSeeText('1 lien actif')
            ->assertSeeInOrder(['<article class="col-xl-8"', '</article>', '<aside class="col-xl-4', 'Ajouter un lien', 'client@example.org', '</aside>'], false)
            ->assertSeeText($reader->email)
            ->assertSeeText('expired@example.org')->assertDontSee('another@example.org')
            ->assertSee($show.'?history=0#share-history')
            ->assertSee(route('knowledge.shares.destroy', [$article, $id]))->assertDontSee(basename($link));
        $this->get($show.'?history=0')->assertSeeText('client@example.org')->assertDontSee('expired@example.org')
            ->assertSeeInOrder(['alert alert-secondary', 'Révoquer le lien pour client@example.org', 'Envoyé par'], false)
            ->assertSee($show.'#share-history')->assertSeeText('Voir tous les liens');
        $this->get(route('knowledge.list'))->assertOk()->assertSeeText('1 lien actif');
        $this->delete(route('knowledge.shares.destroy', [$other, $id]))->assertNotFound();
        $this->delete(route('knowledge.shares.destroy', [$article, $id]), ['from_article' => 1])
            ->assertRedirect($show);
        $this->get($show)->assertDontSeeText('1 lien actif')
            ->assertSeeInOrder(['id="share-history"', 'Lien révoqué.', '</aside>'], false)
            ->assertDontSeeText('Voir uniquement les liens actifs')
            ->assertSeeText('client@example.org')->assertSeeText('Révoqué')
            ->assertSeeText('expired@example.org')->assertSeeText('Expiré')->assertDontSee('another@example.org');
        $this->get(route('knowledge.settings'))->assertOk()->assertSeeText('another@example.org')
            ->assertSeeText('Actif')->assertSeeText('expired@example.org')->assertSeeText('client@example.org');
        $this->actingAsGuest()->get($link)->assertNotFound();
        $this->actingAs($reader)->get($show.'?history=1')->assertDontSee('client@example.org');
    }

    public function test_suspended_reader_links_are_distinct_from_active_admin_links_on_the_same_article(): void
    {
        Mail::fake();
        $admin = $this->admin();
        $parent = $this->shareable();
        $child = Article::factory()->create(['shared' => true, 'parent_id' => $parent->id]);
        $show = route('knowledge.show', $child);
        $this->actingAs(User::factory()->create());
        $this->invite($child, 'never', 'reader-link@example.org');
        $this->actingAs($admin);
        $this->invite($child, 'never', 'admin-link@example.org');
        $this->get($show)->assertOk()->assertSeeText('2 liens actifs');

        $parent->groups()->attach(Group::factory()->create());
        $this->get($show)->assertOk()->assertSeeText('1 lien actif')->assertSeeText('admin-link@example.org')
            ->assertSeeText('Suspendu')->assertSeeText('reader-link@example.org');
        $this->get($show.'?history=0')->assertDontSee('reader-link@example.org');
        $parent->groups()->detach();
        $parent->children_external_sharing = false;
        $parent->save();
        $this->get($show)->assertOk()->assertSeeText('1 lien actif')->assertSeeText('Suspendu')->assertSeeText('reader-link@example.org');
        $this->get(route('knowledge.settings'))->assertSeeText('Suspendu')->assertSeeText('Actif');
    }

    public function test_paginated_article_history_keeps_old_links_visible_after_revocation(): void
    {
        Mail::fake();
        $this->freezeSecond();
        $article = $this->shareable();
        $this->actingAs($this->admin());
        $first = $this->invite($article, 'never', 'first@example.org');
        $id = DB::table('article_shares')->sole()->id;
        for ($i = 1; $i <= 20; $i++) {
            $this->travel(2)->minutes();
            $this->invite($article, 'never', "client{$i}@example.org");
        }

        $show = route('knowledge.show', $article);
        $this->get($show)->assertOk()->assertSeeText('21 liens actifs')
            ->assertDontSee('first@example.org')->assertSee($show.'?shares=2#share-history');
        $this->get($show.'?shares=2')->assertOk()->assertSeeText('first@example.org');
        $this->get($show.'?history=0')->assertOk()->assertSee($show.'?history=0&shares=2#share-history');
        $this->delete(route('knowledge.shares.destroy', [$article, $id]), [
            'from_article' => 1, 'history' => 1, 'shares' => 2,
        ])->assertRedirect($show.'?shares=2');
        $this->get($show.'?shares=2')->assertOk()->assertSeeText('20 liens actifs')
            ->assertSeeText('first@example.org')->assertSeeText('Révoqué');
        $this->actingAsGuest()->get($first)->assertNotFound();
    }

    public function test_guest_access_to_images_is_limited_to_the_shared_content(): void
    {
        Mail::fake();
        Storage::fake('local');
        $this->actingAs($this->admin());
        $image = $this->post(route('knowledge.images.store'), [
            'image' => UploadedFile::fake()->image('capture.png', 40, 25),
        ])->assertCreated()->json('url');
        $article = Article::factory()->create(['shared' => true, 'external_sharing' => false]);
        $this->put(route('knowledge.update', $article), [
            'version' => 1, 'title' => 'Capture', 'body' => ArticleContent::BLOCKS.'<img src="'.$image.'">',
        ])->assertSessionHasNoErrors();
        $link = $this->invite($article);
        $other = $this->invite($this->shareable());
        $path = '/images/'.basename($image);
        $this->actingAsGuest()->get($link)->assertSee(parse_url($link, PHP_URL_PATH).$path, false);
        $this->get($link.$path)->assertOk();
        $this->get($other.$path)->assertNotFound();
        $this->get($image)->assertRedirect();
        $this->travel(61)->minutes();
        $this->get($link.$path)->assertNotFound();
    }

    public function test_missing_permission_private_articles_and_invalid_input_cannot_send_mail(): void
    {
        Mail::fake();
        $article = $this->shareable();
        $user = User::factory()->create();
        $url = route('knowledge.shares.store', $article);
        $this->post($url)->assertRedirect();
        $this->actingAs($user)->post($url, ['email' => 'incorrect', 'duration' => 'forever'])
            ->assertSessionHasErrors(['email', 'duration']);
        $this->post($url)->assertSessionHasErrors(['email', 'duration']);
        $article->groups()->attach(Group::factory()->create());
        $this->post($url)->assertNotFound();
        $private = Article::factory()->create(['user_id' => $user->id]);
        $this->post(route('knowledge.shares.store', $private))->assertForbidden();
        $this->get(route('knowledge.edit', $private))->assertDontSee('name="external_sharing"', false);
        $this->put(route('knowledge.update', $private), [
            'version' => 1, 'title' => $private->title, 'external_sharing' => 'allow', 'children_external_sharing' => 'allow',
        ])->assertSessionHasErrors(['external_sharing', 'children_external_sharing']);
        $admin = $this->admin();
        $private = Article::factory()->create(['user_id' => $admin->id]);
        $this->actingAs($admin)->post(route('knowledge.shares.store', $private))->assertForbidden();
        Mail::assertNothingSent();
        $this->assertDatabaseCount('article_shares', 0);
    }

    public function test_losing_group_access_and_archiving_cut_off_a_link(): void
    {
        Mail::fake();
        $article = $this->shareable();
        $admin = $this->admin();
        $reader = User::factory()->create();
        $this->actingAs($reader);
        $link = $this->invite($article);
        $article->groups()->attach(Group::factory()->create());
        $this->actingAsGuest()->get($link)->assertNotFound();
        $article->groups()->detach();
        $archive = route('knowledge.archive', $article);
        $this->actingAs($admin)->patch($archive, ['version' => 1])->assertSessionHasNoErrors();
        $this->patch($archive, ['version' => 2])->assertSessionHasNoErrors();
        $this->actingAsGuest()->get($link)->assertNotFound();
    }

    public function test_failed_mail_does_not_leave_an_active_link_or_claim_delivery(): void
    {
        Exceptions::fake();
        Mail::shouldReceive('to')->once()->with('client@example.org')->andReturnSelf();
        Mail::shouldReceive('send')->once()->andThrow(new RuntimeException('Delivery failed'));
        $article = $this->shareable();
        $this->actingAs(User::factory()->create())->post(route('knowledge.shares.store', $article), [
            'email' => 'client@example.org', 'duration' => '1h',
        ])->assertRedirect(route('knowledge.show', $article))->assertSessionHasErrors('email');
        $this->assertDatabaseCount('article_shares', 0);
        Exceptions::assertReported(RuntimeException::class);
    }

    public function test_admin_configures_sharing_in_the_editor_and_sees_the_same_send_form_as_a_reader(): void
    {
        $admin = $this->admin();
        $reader = User::factory()->create();
        $root = Article::factory()->create(['shared' => true]);
        $child = Article::factory()->create(['shared' => true, 'parent_id' => $root->id]);
        $rules = route('knowledge.update', $root);
        $this->actingAs($admin)->put($rules, ['title' => $root->title, 'version' => 1, 'external_sharing' => 'allow'])
            ->assertRedirect(route('knowledge.show', $root));
        foreach ([$admin, $reader] as $user) {
            $this->actingAs($user)->get(route('knowledge.show', $child))->assertOk()
                ->assertSee('id="share-email"', false)->assertSeeText('Envoyer le lien')
                ->assertDontSee('name="external_sharing"', false)->assertDontSee('name="children_external_sharing"', false)
                ->assertDontSeeText('Historique des partages');
        }
        $this->actingAs($admin)->put($rules, [
            'title' => $root->title, 'version' => 2, 'children_external_sharing' => 'deny',
        ])->assertSessionHasNoErrors();
        $this->get(route('knowledge.show', $root))->assertSee('id="share-button" aria-haspopup="dialog"', false);
        $this->actingAs($reader)->get(route('knowledge.show', $child))->assertSee('id="share-button" disabled', false);
        $this->actingAs($admin)->put($rules, [
            'title' => $root->title, 'version' => 3, 'children_external_sharing' => 'inherit',
        ])->assertSessionHasNoErrors();
        $this->actingAs($reader)->get(route('knowledge.show', $child))->assertSee('id="share-button" aria-haspopup="dialog"', false);
        $this->actingAs($admin)->put($rules, [
            'title' => $root->title, 'version' => 4, 'external_sharing' => 'invalid', 'children_external_sharing' => 'invalid',
        ])->assertSessionHasErrors(['external_sharing', 'children_external_sharing']);
    }

    public function test_folder_access_and_external_sharing_rules_stay_in_the_draft_until_publication(): void
    {
        Mail::fake();
        $admin = $this->admin();
        $group = Group::factory()->create(['knowledge_only' => true, 'name' => 'Comptabilité']);
        $reader = User::factory()->create();
        $reader->groups()->attach($group);
        $root = $this->shareable();
        $root->groups()->attach($group);
        $folder = Article::factory()->create(['shared' => true, 'parent_id' => $root->id, 'external_sharing' => false]);
        $child = Article::factory()->create(['shared' => true, 'parent_id' => $folder->id]);
        $url = route('knowledge.update', $folder);
        $fields = ['title' => 'Factures', 'version' => 1];
        $this->actingAs($admin)->get(route('knowledge.edit', $folder))->assertOk()
            ->assertSee('data-share-children="1"', false)->assertSee('data-reader-groups="Hérité de '.$root->title.' · Groupes : Comptabilité"', false)
            ->assertSee('name="external_sharing" value="deny"', false);
        $draft = $this->putJson($url, $fields + [
            'intent' => 'draft', 'external_sharing' => 'inherit', 'children_external_sharing' => 'allow',
            'audience' => 'groups', 'groups' => [$group->id],
        ])->assertOk()->json();
        $this->get($draft['url'])->assertOk()
            ->assertSee('name="external_sharing" value="inherit"', false)
            ->assertSee('name="children_external_sharing" value="allow"', false);
        $this->actingAs($reader)->post(route('knowledge.shares.store', $child))->assertForbidden();
        $this->assertDatabaseMissing('article_group', ['article_id' => $folder->id]);
        $this->actingAs($admin)->put($url, $fields + [
            'intent' => 'publish', 'draft_id' => $draft['id'], 'draft_version' => $draft['version'],
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('article_group', ['article_id' => $folder->id, 'group_id' => $group->id]);
        $this->assertNull($folder->refresh()->external_sharing);
        $this->assertTrue($folder->children_external_sharing);
        $this->actingAs($reader);
        $link = $this->invite($child);
        $this->actingAs($admin)->putJson($url, [
            'title' => 'Factures', 'version' => 2, 'intent' => 'draft', 'children_external_sharing' => 'deny',
        ])->assertOk();
        $this->actingAsGuest()->get($link)->assertOk();
    }

    public function test_external_link_follows_publications_and_never_renders_the_draft(): void
    {
        Mail::fake();
        $article = $this->shareable();
        $admin = $this->admin();
        $this->actingAs($admin);
        $link = $this->invite($article);
        $fields = ['version' => 1, 'title' => 'Nouvelle version', 'body' => 'Nouveau contenu'];
        $this->put(route('knowledge.update', $article), $fields + ['intent' => 'draft'])->assertSessionHasNoErrors();
        $this->actingAsGuest()->get($link)->assertSeeText($article->title)->assertDontSeeText('Nouveau contenu');
        $draft = DB::table('article_drafts')->sole();
        $this->actingAs($admin)->put(route('knowledge.update', $article), $fields + [
            'intent' => 'publish', 'draft_id' => $draft->id, 'draft_version' => $draft->version,
        ])->assertSessionHasNoErrors();
        $this->actingAsGuest()->get($link)->assertSeeText('Nouveau contenu');
    }
}
