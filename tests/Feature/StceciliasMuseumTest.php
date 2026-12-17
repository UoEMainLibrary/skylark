<?php

use App\Filament\Resources\StceciliasEvents\Pages\EditStceciliasEvent;
use App\Filament\Resources\StceciliasPages\Pages\CreateStceciliasPage;
use App\Filament\Resources\StceciliasPages\Pages\EditStceciliasPage;
use App\Filament\Resources\StceciliasPages\Pages\ManageStceciliasPages;
use App\Models\StceciliasEvent;
use App\Models\StceciliasPage;
use App\Models\User;
use Database\Seeders\StceciliasMuseumSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config(['stcecilias.museum_enabled' => true]);
    Http::preventStrayRequests();
});

it('renders the four populated milestone pages without a catalogue request', function (string $path, string $text): void {
    $this->seed(StceciliasMuseumSeeder::class);
    $this->get($path)->assertSuccessful()->assertSee($text)->assertDontSee('<form', false);
    Http::assertNothingSent();
})->with([
    ['/stcecilias', 'A Live Museum of Music'],
    ['/stcecilias/planning-your-visit', 'Wheelchairs and lift'],
    ['/stcecilias/venue-hire', '£960'],
    ['/stcecilias/whats-on', 'What’s on'],
]);

it('links collection exploration to the location query on MIMEd', function (): void {
    $this->withoutVite();
    config(['app.url' => 'https://test.collections.ed.ac.uk']);
    StceciliasPage::factory()->create(['slug' => 'home']);
    $url = rtrim((string) config('app.url'), '/')
        .route('mimed.search.index', ['query' => config('stcecilias.collection_query')], false);

    $this->get('/stcecilias')->assertSuccessful()->assertSee(e($url), false)->assertDontSee('Refine Results');
});

it('uses root-relative museum links on the dedicated St Cecilia host', function (): void {
    $this->withoutVite();
    config(['collections.domains' => ['test.stcecilias.ed.ac.uk' => 'stcecilias']]);
    StceciliasPage::factory()->create(['slug' => 'home']);
    StceciliasPage::factory()->create(['slug' => 'planning-your-visit']);

    $this->get('http://test.stcecilias.ed.ac.uk/stcecilias')
        ->assertSuccessful()
        ->assertSee('href="http://test.stcecilias.ed.ac.uk/planning-your-visit"', false)
        ->assertDontSee('href="http://test.stcecilias.ed.ac.uk/stcecilias/planning-your-visit"', false);
});

it('hides unpublished pages and hides preview routes when the switch is off', function (): void {
    StceciliasPage::factory()->create(['slug' => 'venue-hire', 'is_visible' => false]);
    $this->get('/stcecilias/venue-hire')->assertNotFound();
    config(['stcecilias.museum_enabled' => false]);
    $this->get('/stcecilias/planning-your-visit')->assertNotFound();
});

it('lists upcoming and ongoing events in order while excluding hidden and finished events', function (): void {
    $this->travelTo(now()->setDate(2026, 11, 3)->setTime(12, 0));
    StceciliasPage::factory()->create(['slug' => 'whats-on']);
    StceciliasEvent::factory()->create(['title' => 'Ongoing trail', 'starts_at' => now()->subDay(), 'ends_at' => now()->addDay()]);
    StceciliasEvent::factory()->create(['title' => 'Future concert', 'starts_at' => now()->addDay(), 'ends_at' => now()->addDays(2)]);
    StceciliasEvent::factory()->create(['title' => 'Finished concert', 'starts_at' => now()->subDays(2), 'ends_at' => now()->subDay()]);
    StceciliasEvent::factory()->create(['title' => 'Hidden concert', 'is_visible' => false]);
    $this->get('/stcecilias/whats-on')->assertSuccessful()->assertSeeInOrder(['Ongoing trail', 'Future concert'])->assertDontSee('Finished concert')->assertDontSee('Hidden concert');
});

it('paginates events and provides an honest empty state', function (): void {
    StceciliasPage::factory()->create(['slug' => 'whats-on']);
    $this->get('/stcecilias/whats-on')->assertSee('There are no upcoming events');
    StceciliasEvent::factory()->count(13)->create();
    $this->get('/stcecilias/whats-on')->assertViewHas('events', fn ($events) => $events->count() === 12 && $events->total() === 13);
    $this->get('/stcecilias/whats-on?page=2')->assertViewHas('events', fn ($events) => $events->count() === 1);
});

it('sanitizes rich content and escapes page titles', function (): void {
    StceciliasPage::factory()->create(['slug' => 'venue-hire', 'title' => '<script>titleAttack()</script>', 'body' => '<p>Safe copy</p><script>bodyAttack()</script><a href="javascript:alert(1)">Bad link</a>']);
    $this->get('/stcecilias/venue-hire')->assertSuccessful()->assertSee('Safe copy')->assertDontSee('<script>titleAttack()', false)->assertDontSee('<script>bodyAttack()', false)->assertDontSee('href="javascript:', false);
});

it('preserves editorial changes when the milestone is reseeded', function (): void {
    $this->seed(StceciliasMuseumSeeder::class);
    StceciliasPage::where('slug', 'home')->update(['title' => 'Sarah’s edited title']);
    $this->seed(StceciliasMuseumSeeder::class);
    expect(StceciliasPage::count())->toBe(4)->and(StceciliasEvent::count())->toBe(11);
    expect(StceciliasPage::where('slug', 'home')->first()->title)->toBe('Sarah’s edited title');
});

it('updates the original homepage and event defaults on reseed', function (): void {
    $this->seed(StceciliasMuseumSeeder::class);
    StceciliasPage::where('slug', 'home')->update([
        'title' => 'A living museum of music',
        'image_path' => 'stcecilias/concert-room.jpg',
        'image_alt' => 'Musicians in the elliptical Sypert Concert Room. Photograph: Jim Stephenson.',
    ]);
    StceciliasEvent::where('slug', 'volunteer-led-tour-7')->update(['price' => 'Free / Donations appreciated']);

    $this->seed(StceciliasMuseumSeeder::class);

    $this->get('/stcecilias')->assertSee('A Live Museum of Music')->assertSee('gallery-visitors.webp');
    expect(StceciliasEvent::where('slug', 'volunteer-led-tour-7')->value('price'))->toBe('Free / donations appreciated');
});

it('shows the University logo and Heritage Collections link in the museum header', function (): void {
    StceciliasPage::factory()->create(['slug' => 'home']);

    $this->get('/stcecilias')->assertSuccessful()->assertSeeInOrder([
        '<div class="sch-university">',
        'href="https://library.ed.ac.uk/heritage-collections">Heritage Collections',
        'href="https://www.ed.ac.uk/"><img',
        'collections/mimed/images/university-logo.png',
        'alt="The University of Edinburgh"',
        '<header class="sch-header">',
    ], false);
});

it('requires authentication for the museum editors', function (): void {
    $this->get('/admin/stcecilias-pages')->assertRedirect();
    $this->get('/admin/stcecilias-events')->assertRedirect();
});

it('allows an authorized editor to edit public page content and validates slugs', function (): void {
    $user = User::factory()->create();
    config(['filament.admin_emails' => [$user->email]]);
    $this->actingAs($user);
    $page = StceciliasPage::factory()->create(['slug' => 'venue-hire']);
    Livewire::test(EditStceciliasPage::class, ['record' => $page->id])
        ->fillForm(['title' => 'Edited venue title', 'slug' => 'venue-hire', 'is_visible' => true])
        ->call('save')->assertHasNoFormErrors();
    $this->get('/stcecilias/venue-hire')->assertSee('Edited venue title');
    Livewire::test(EditStceciliasPage::class, ['record' => $page->id])
        ->fillForm(['slug' => 'unroutable-page'])
        ->call('save')->assertHasNoFormErrors();
    expect($page->fresh()->slug)->toBe('venue-hire');
});

it('rejects events ending before their start and accepts editing a booking link', function (): void {
    $user = User::factory()->create();
    config(['filament.admin_emails' => [$user->email]]);
    $this->actingAs($user);
    $event = StceciliasEvent::factory()->create();
    Livewire::test(EditStceciliasEvent::class, ['record' => $event->id])
        ->fillForm(['starts_at' => '2026-11-20 15:00:00', 'ends_at' => '2026-11-20 14:00:00'])
        ->call('save')->assertHasFormErrors(['ends_at']);
    Livewire::test(EditStceciliasEvent::class, ['record' => $event->id])
        ->fillForm(['booking_url' => 'https://example.com/tickets'])
        ->call('save')->assertHasNoFormErrors();
    expect($event->fresh()->booking_url)->toBe('https://example.com/tickets');
});

it('renders the BSL video and source pricing through the editable sections', function (): void {
    $this->seed(StceciliasMuseumSeeder::class);
    $this->get('/stcecilias/planning-your-visit')->assertSuccessful()
        ->assertSee('Visitor information in British Sign Language')->assertSee('<video', false)
        ->assertSee('guides.bloombergconnects.org', false);
    $this->get('/stcecilias/venue-hire')->assertSuccessful()->assertSee('£216')->assertSee('£1050')->assertSee('Venue Hire Terms and Conditions');
});

it('denies museum administration to users outside the configured admin list', function (): void {
    $this->actingAs(User::factory()->create());
    config(['filament.admin_emails' => []]);
    $this->get('/admin/stcecilias-pages')->assertForbidden();
    $this->get('/admin/stcecilias-events')->assertForbidden();
});

it('shows practical information before the hero and puts events before editorial content', function (): void {
    $this->seed(StceciliasMuseumSeeder::class);
    $this->get('/stcecilias')->assertSuccessful()->assertSeeInOrder([
        'Free admission', 'Tuesday–Saturday, 10:00–17:00', 'A Live Museum of Music',
        'See what’s on', 'id="whats-on"', 'Music, history and discovery',
    ], false)->assertSee('gallery-visitors.webp')->assertSee('Visitors looking at string instruments in a gallery display case.')->assertSee('Footer useful links')->assertSee('SCHEvents@ed.ac.uk');
});

it('uses the visitor editor as the single source for hours and admission across all four pages', function (): void {
    $this->seed(StceciliasMuseumSeeder::class);
    $user = User::factory()->create();
    config(['filament.admin_emails' => [$user->email]]);
    $this->actingAs($user);
    $page = StceciliasPage::where('slug', 'planning-your-visit')->firstOrFail();
    Livewire::test(EditStceciliasPage::class, ['record' => $page->id])
        ->fillForm([
            'visitor_information' => [
                'opening_hours' => 'Wednesday–Saturday, 11:00–16:00',
                'admission' => 'Free entry for everyone',
                'address' => '50 Niddry Street, Edinburgh',
                'notice' => 'Closed for maintenance on 10 November.',
            ],
        ])->call('save')->assertHasNoFormErrors();
    foreach (['/stcecilias', '/stcecilias/planning-your-visit', '/stcecilias/venue-hire', '/stcecilias/whats-on'] as $path) {
        $this->get($path)->assertSuccessful()->assertSee('Wednesday–Saturday, 11:00–16:00')->assertSee('Free entry for everyone')->assertSee('Closed for maintenance on 10 November.');
    }
});

it('makes venue pricing tables named keyboard-accessible scroll regions', function (): void {
    $this->seed(StceciliasMuseumSeeder::class);
    $this->get('/stcecilias/venue-hire')->assertSuccessful()
        ->assertSee('tabindex="0" role="region" aria-label="Sypert Concert Room pricing (Laigh Hall included if needed) — scroll to see all columns"', false)
        ->assertSee('tabindex="0" role="region" aria-label="Laigh Hall pricing — scroll to see all columns"', false);
});

it('renders published nested museum pages with local audio and keeps drafts hidden', function (): void {
    StceciliasPage::factory()->create([
        'slug' => 'tours/binks/harpsichords',
        'sections' => [[
            'heading' => 'Audio guide',
            'anchor' => 'listen',
            'audio_url' => '/storage/stcecilias/migration/harpsichords.mp3',
        ]],
        'is_visible' => true,
    ]);
    StceciliasPage::factory()->create(['slug' => 'research', 'is_visible' => false]);

    $this->get('/stcecilias/tours/binks/harpsichords')->assertSuccessful()
        ->assertSee('id="listen"', false)->assertSee('<audio', false)
        ->assertSee('/storage/stcecilias/migration/harpsichords.mp3');
    $this->get('/stcecilias/research')->assertNotFound();
});

it('keeps past events browsable and omits booking links for finished events', function (): void {
    StceciliasPage::factory()->create(['slug' => 'whats-on', 'is_visible' => true]);
    StceciliasEvent::factory()->create([
        'slug' => 'archived-concert',
        'title' => 'Archived concert',
        'starts_at' => now()->subWeek(),
        'ends_at' => now()->subWeek()->addHour(),
        'booking_url' => 'https://example.com/expired-booking',
        'is_visible' => true,
    ]);
    StceciliasEvent::factory()->create([
        'slug' => 'private-concert',
        'is_visible' => false,
    ]);

    $this->get('/stcecilias/whats-on')->assertSuccessful()->assertDontSee('Archived concert');
    $this->get('/stcecilias/whats-on/archive')->assertSuccessful()->assertSee('Archived concert');
    $this->get('/stcecilias/event/archived-concert')->assertSuccessful()
        ->assertSee('Archived concert')->assertDontSee('https://example.com/expired-booking');
    $this->get('/stcecilias/event/private-concert')->assertNotFound();
});

it('rejects staging imports addressed to the production site before reading the bundle', function (): void {
    config(['app.url' => 'https://collections.ed.ac.uk']);

    $this->artisan('app:import-stcecilias-content', ['directory' => '/missing', '--staging' => true])
        ->expectsOutput('Run this from the local SQLite preview or the enabled Collections staging site.')
        ->assertFailed();

    expect(StceciliasPage::count())->toBe(0)->and(StceciliasEvent::count())->toBe(0);
});

it('leaves deleted events deleted when the WordPress snapshot is imported again', function (): void {
    config(['app.url' => 'https://test.collections.ed.ac.uk']);
    StceciliasPage::factory()->create(['slug' => 'planning-your-visit']);
    StceciliasPage::factory()->create(['slug' => 'venue-hire']);
    $event = StceciliasEvent::factory()->create(['body' => null]);
    $event->delete();

    $bundle = Storage::fake('local');
    $bundle->put('content.json', json_encode([
        'media' => [],
        'pages' => [],
        'events' => [['slug' => $event->slug, 'body' => 'Original event copy']],
        'existing_media' => [],
        'visitor_guide' => '',
    ], JSON_THROW_ON_ERROR));

    $this->artisan('app:import-stcecilias-content', ['directory' => $bundle->path(''), '--staging' => true])
        ->assertSuccessful();

    $this->assertSoftDeleted($event);
    expect($event->fresh()->body)->toBeNull();
});

it('renders menu children only beneath a published parent and preserves ordinary page access', function (): void {
    StceciliasPage::factory()->create(['slug' => 'home']);
    $parent = StceciliasPage::factory()->create(['slug' => 'whats-on', 'is_visible' => true]);
    StceciliasPage::factory()->create([
        'slug' => 'festival',
        'title' => 'Festival',
        'navigation_label' => 'Summer festival',
        'show_in_navigation' => true,
        'navigation_parent_id' => $parent->id,
        'is_visible' => true,
    ]);
    $this->get('/stcecilias')->assertSuccessful()->assertSee('Summer festival')->assertSee('More in');
    $parent->update(['is_visible' => false]);
    $this->get('/stcecilias')->assertSuccessful()->assertDontSee('Summer festival');
    $this->get('/stcecilias/festival')->assertSuccessful();
});

it('shows blog cards and leaves unpublished articles out', function (): void {
    StceciliasPage::factory()->create(['slug' => 'blog', 'is_visible' => true]);
    StceciliasPage::factory()->create(['slug' => 'blog/story', 'title' => 'Museum story', 'is_visible' => true]);
    StceciliasPage::factory()->create(['slug' => 'blog/draft', 'title' => 'Hidden story', 'is_visible' => false]);

    $this->get('/stcecilias/blog')->assertSuccessful()->assertSee('Museum story')
        ->assertSee('Read more')->assertDontSee('Hidden story');
});

it('links an event back to What’s On without the archive link', function (): void {
    StceciliasPage::factory()->create(['slug' => 'whats-on', 'is_visible' => true]);
    $event = StceciliasEvent::factory()->create(['is_visible' => true]);

    $this->get('/stcecilias/event/'.$event->slug)->assertSuccessful()
        ->assertSee('Back to What’s On')->assertDontSee('Past events');
});

it('prepares old WordPress URLs as permanent redirects to their new destinations', function (): void {
    config(['app.url' => 'https://collections.ed.ac.uk']);
    $this->get('https://www.stcecilias.ed.ac.uk/binks-harpsichord/')
        ->assertRedirect('https://collections.ed.ac.uk/stcecilias/tours/binks/harpsichords')
        ->assertStatus(301);
    $this->get('https://collections.ed.ac.uk/stcecilias/binks-harpsichord')
        ->assertRedirect(url('/stcecilias/tours/binks/harpsichords'))
        ->assertStatus(301);
});

it('rejects self-parenting and nested menu parents', function (): void {
    $parent = StceciliasPage::factory()->create(['slug' => 'about-us']);
    $child = StceciliasPage::factory()->create(['slug' => 'history', 'navigation_parent_id' => $parent->id]);

    expect(fn () => $parent->update(['navigation_parent_id' => $child->id]))
        ->toThrow(ValidationException::class);
    expect(fn () => $child->update(['navigation_parent_id' => $child->id]))
        ->toThrow(ValidationException::class);
});

it('rejects the homepage as a dropdown parent', function (): void {
    $home = StceciliasPage::factory()->create(['slug' => 'home']);
    $page = StceciliasPage::factory()->create(['slug' => 'tours']);

    expect(fn () => $page->update(['navigation_parent_id' => $home->id]))
        ->toThrow(ValidationException::class);
    expect($page->fresh()->navigation_parent_id)->toBeNull();
});

it('uses a migrated article image when a blog card has no manually selected main image', function (): void {
    $post = StceciliasPage::factory()->make([
        'slug' => 'blog/story',
        'image_path' => null,
        'body' => '<p>Story</p><img src="/storage/stcecilias/migration/story.jpg">',
    ]);

    expect($post->blogCardImageUrl())->toBe('/storage/stcecilias/migration/story.jpg');
});

it('highlights an editor-selected event and hides the highlight as soon as the event ends', function (): void {
    $this->freezeTime();
    $home = StceciliasPage::factory()->create(['slug' => 'home']);
    StceciliasEvent::factory()->create(['title' => 'Ongoing family trail', 'starts_at' => now()->subDay(), 'ends_at' => now()->addWeek()]);
    $concert = StceciliasEvent::factory()->create(['title' => 'Featured concert', 'starts_at' => now()->addHour(), 'ends_at' => now()->addHours(2)]);

    $this->get('/stcecilias')->assertDontSee('Event Highlight')->assertSee('Ongoing family trail');
    $user = User::factory()->create();
    config(['filament.admin_emails' => [$user->email]]);
    Livewire::actingAs($user)->test(EditStceciliasPage::class, ['record' => $home->id])
        ->fillForm(['highlighted_event_id' => $concert->id])
        ->call('save')->assertHasNoFormErrors();

    $this->get('/stcecilias')->assertSeeInOrder(['Event Highlight', 'Featured concert', 'Ongoing family trail'])
        ->assertSee('href="'.route('stcecilias.museum.event', ['slug' => $concert->slug]).'"', false);

    $this->travel(3)->hours();
    $this->get('/stcecilias')->assertDontSee('Event Highlight')->assertSee('Ongoing family trail');
});

it('saves a gallery heading and preserves alignment on rich text images', function (): void {
    Storage::fake('public')->put('display.webp', 'image');
    $page = StceciliasPage::factory()->create([
        'slug' => 'exhibition',
        'gallery' => [['path' => 'display.webp', 'alt' => 'Instruments on display']],
        'sections' => [['heading' => 'Guide', 'content' => '<p style="text-align: center"><img src="/guide.png" width="280"></p>']],
    ]);
    $this->get('/stcecilias/exhibition')->assertSee('Discover our spaces');
    $user = User::factory()->create();
    config(['filament.admin_emails' => [$user->email]]);
    Livewire::actingAs($user)->test(EditStceciliasPage::class, ['record' => $page->id])
        ->fillForm(['gallery_heading' => 'Exhibition photographs'])
        ->call('save')->assertHasNoFormErrors();

    $this->get('/stcecilias/exhibition')->assertSee('<h2>Exhibition photographs</h2>', false)
        ->assertSee('aria-label="Exhibition photographs. Scroll to see all images."', false)
        ->assertSee('<p style="text-align: center;"><img src="/guide.png" width="280"', false);
});

it('offers a blog post shortcut with the correct slug prefix', function (): void {
    StceciliasPage::factory()->create(['slug' => 'blog']);
    $user = User::factory()->create();
    config(['filament.admin_emails' => [$user->email]]);
    $this->actingAs($user)->get('/admin/stcecilias-pages')->assertSee('New blog post')->assertSee('Reorder pages');
    $this->get('/admin/stcecilias-pages/create?blog=1')->assertSuccessful()->assertSee('blog/');
    Livewire::test(CreateStceciliasPage::class)
        ->fillForm(['title' => 'Instrument of the month', 'slug' => 'blog/instrument-of-the-month', 'is_visible' => true])
        ->call('create')->assertHasNoFormErrors();

    $this->get('/stcecilias/blog')->assertSee('Instrument of the month');
});

it('uploads an image through the blog image block action', function (): void {
    Storage::fake('public');
    $user = User::factory()->create();
    config(['filament.admin_emails' => [$user->email]]);

    $article = Livewire::actingAs($user)->test(CreateStceciliasPage::class);
    $action = TestAction::make('customBlock')->schemaComponent('body', 'form')->arguments([
        'id' => 'blog-image',
        'mode' => 'insert',
        'editorSelection' => ['type' => 'text', 'anchor' => 1, 'head' => 1],
    ]);

    $article->mountAction($action)->assertActionMounted($action);
    $imageKey = array_key_first($article->get('mountedActions.0.data.images'));
    $imageState = "mountedActions.0.data.images.{$imageKey}";

    $article->set("{$imageState}.alt", 'A viola')
        ->set("{$imageState}.caption", 'A museum instrument')
        ->upload("{$imageState}.path.image", [UploadedFile::fake()->image('viola.jpg')])
        ->callMountedAction()
        ->assertHasNoActionErrors()
        ->assertDispatched('run-rich-editor-commands');

    expect(Storage::disk('public')->files('stcecilias/blog'))->toHaveCount(1);
});

it('saves captioned blog image blocks between paragraphs and escapes their text', function (): void {
    Storage::fake('public')->put('stcecilias/blog/viola.jpg', 'image');
    $user = User::factory()->create();
    config(['filament.admin_emails' => [$user->email]]);

    $images = [['path' => 'stcecilias/blog/viola.jpg', 'alt' => 'A viola', 'caption' => 'A <rare> viola']];
    $block = '<div data-type="customBlock" data-id="blog-image" data-config="'.e(json_encode(['images' => $images])).'"></div>';

    Livewire::actingAs($user)->test(CreateStceciliasPage::class)
        ->assertSee('Use Blocks in the toolbar')
        ->fillForm([
            'title' => 'Viola story',
            'slug' => 'blog/viola-story',
            'is_visible' => true,
            'body' => '<p>Text before the image.</p>'.$block.'<p>Text after the image.</p>',
        ])
        ->call('create')->assertHasNoFormErrors();

    $this->get('/stcecilias/blog/viola-story')->assertSuccessful()
        ->assertSeeInOrder(['Text before the image.', '<figure>', 'alt="A viola"', '<figcaption>A &lt;rare&gt; viola</figcaption>', '</figure>', 'Text after the image.'], false);
});

it('keeps migrated pairs and their captions together when viewing and saving an article', function (): void {
    Storage::fake('public');
    $post = StceciliasPage::factory()->create([
        'slug' => 'blog/cant-stop-the-music',
        'is_visible' => true,
        'body' => '<figure><figure><img src="/storage/stcecilias/migration/kora.jpg"><figcaption>Playing the kora</figcaption></figure>'
            .'<figure><img src="/storage/stcecilias/migration/viola.jpg"><figcaption>Playing the viola</figcaption></figure></figure>',
    ]);
    $url = '/stcecilias/blog/cant-stop-the-music';
    $expected = ['sch-blog-image-group', '<figure>', 'kora.jpg', '<figcaption>Playing the kora</figcaption>', '</figure>', '<figure>', 'viola.jpg', '<figcaption>Playing the viola</figcaption>'];

    $this->get($url)->assertSuccessful()->assertSeeInOrder($expected, false);

    $user = User::factory()->create();
    config(['filament.admin_emails' => [$user->email]]);
    Livewire::actingAs($user)->test(EditStceciliasPage::class, ['record' => $post->id])
        ->call('save')->assertHasNoFormErrors();

    $this->get($url)->assertSuccessful()->assertSeeInOrder($expected, false);
    expect($post->fresh()->blogCardImageUrl())->toBe('/storage/stcecilias/migration/kora.jpg');
});

it('applies the page reorder control to the public menu', function (): void {
    StceciliasPage::factory()->create(['slug' => 'home']);
    $about = StceciliasPage::factory()->create(['slug' => 'about-us', 'title' => 'About the Hall', 'navigation_order' => 1]);
    $visit = StceciliasPage::factory()->create(['slug' => 'planning-your-visit', 'title' => 'Plan a visit', 'navigation_order' => 2]);
    $user = User::factory()->create();
    config(['filament.admin_emails' => [$user->email]]);
    Livewire::actingAs($user)->test(ManageStceciliasPages::class)
        ->call('toggleTableReordering')
        ->call('reorderTable', [$visit->id, $about->id]);

    $this->get('/stcecilias')->assertSeeInOrder(['Plan a visit', 'About the Hall']);
});

it('removes the migrated QR separator while preserving other visitor content', function (): void {
    $migration = require database_path('migrations/2026_11_27_132718_add_gallery_heading_and_highlighted_event_to_stcecilias_pages_table.php');
    $migration->down();

    $qrContent = '<p><a href="https://guides.bloombergconnects.org/">Scan the QR code below!</a><img src="/storage/stcecilias/migration/875fded67d80-stCeciliasHallTheUniversityOfEdinburgh_digital_AwarenessSign.black_.png" width="280" height="285" /></p><hr /><p>Explore the instruments.</p><hr /><p>Visitor information.</p>';
    $sections = [
        ['heading' => 'Using the digital guide', 'content' => $qrContent],
        ['heading' => 'Accessibility', 'content' => '<p>Step-free access</p><hr /><p>Contact us</p>'],
    ];
    $page = StceciliasPage::factory()->create(['slug' => 'planning-your-visit', 'sections' => $sections]);
    $otherPage = StceciliasPage::factory()->create(['slug' => 'another-guide', 'sections' => $sections]);

    $migration->up();

    $expectedSections = $sections;
    $expectedSections[0]['content'] = str_replace('</p><hr /><p>Explore', '</p><p>Explore', $qrContent);
    expect($page->fresh()->sections)->toBe($expectedSections)
        ->and($otherPage->fresh()->sections)->toBe($sections);
});
