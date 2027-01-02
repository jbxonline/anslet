# Publish FAQs, search Markdown guides and host forums in Laravel

[![Latest Version on Packagist](https://img.shields.io/packagist/v/jbxonline/anslet.svg?style=flat-square)](https://packagist.org/packages/jbxonline/anslet)
[![MIT License](https://img.shields.io/badge/license-MIT-brightgreen.svg?style=flat-square)](LICENSE.md)
[![Total Downloads](https://img.shields.io/packagist/dt/jbxonline/anslet.svg?style=flat-square)](https://packagist.org/packages/jbxonline/anslet)

Anslet adds a support dashboard to your Laravel application. Manage [private support tickets](#support-tickets), publish FAQs, host [forum discussions](#forums) and [channels](#channels), exchange [direct messages](#direct-messages), and write and search [Markdown articles](#create-a-knowledge-base).

Your application handles sign-in and decides who can read each section. Use [your own Blade layout](#host-layouts) for documentation, knowledge bases and FAQs. Anslet includes standalone views and [Laravel Scout](https://laravel.com/php/docs/13.x/scout), so you can get started without a frontend build or a separate search service.

## Installation

Anslet requires PHP 8.3 or later and Laravel 13.

Install the package via Composer.

```bash
composer require jbxonline/anslet
```

Publish the configuration and run the migrations.

```bash
php artisan vendor:publish --tag="anslet-config"
php artisan migrate
```

Laravel discovers the service provider automatically. Anslet loads its migrations directly from the package.

### Check your installation

After installation or an upgrade, run the following command from your Laravel application.

```bash
php artisan anslet:doctor
```

The command checks Laravel compatibility, Anslet migrations, administrator access, registered Blade layouts, knowledge base storage, the Scout engine and the bundled editor files. It also checks agent connections, ticket email and live channels when enabled. A new installation warns about administrator access until you [configure an administrator](#configuration).

Errors return exit code `1`. Warnings about access, layouts or optional integrations leave the exit code at `0` when there are no errors. Use `php artisan anslet:doctor --strict` to fail a deployment check on either warnings or errors.

The checks leave application data unchanged. They inspect configuration, database metadata and saved layout selections. For disk storage, they check local directory permissions or request remote file metadata. They do not write test files, run migrations, sign in as a user, send email, query a search index or open a WebSocket connection. Test live delivery separately.

## Configuration

By default, nobody can access the dashboard or manage roles. Configure both permissions in [`config/anslet.php`](config/anslet.php). In this example, two people can administer Anslet and only the owner can [manage roles](#manage-roles).

```php
'admins' => [
    'emails' => ['admin@example.com', 'owner@example.com'],
    'role' => null,
    'role_id' => null,
],
'role_managers' => [
    'emails' => ['owner@example.com'],
    'role' => null,
    'role_id' => null,
],
```

Each rule accepts a matching email **or** Spatie role. Email addresses must match exactly. If your user model implements Laravel's `MustVerifyEmail` contract, the address must also be verified for email access.

If your user model uses the `HasRoles` trait from [Spatie Laravel Permission](https://spatie.be/docs/laravel-permission), set `role` to a role name on the current guard. Set `role_id` instead to keep access across renames. In both rules, `role_id` takes precedence over `role` and works independently of the role driver.

For application-specific rules, optionally [define Laravel gates](docs/development/roles.md#optional-gate-overrides). `anslet.admin` replaces the `admins` check and `anslet.manage-roles` replaces the `role_managers` check. A denial overrides a matching configuration entry.

### Host layouts

You can put documentation at `/docs` with your site's header, navigation, account menu and footer. Anslet handles the contents tree, search, articles and permissions. Each Documentation, Knowledge base or FAQ section can use a different layout.

**Register a layout.** Run `php artisan migrate` after upgrading. In your application's `config/anslet.php`, give each Blade component a stable key and a name for the dashboard. Start the key with a letter and use up to 64 letters, digits, hyphens or underscores. Use the component name without `x-`.

```php
'layouts' => [
    'website' => ['name' => 'Main website', 'component' => 'layouts.website'],
    'application' => ['name' => 'Application', 'component' => 'layouts.app'],
],
```

Anslet passes the page title as `$title` and the reader as `$slot`. If your existing `<x-layouts.website>` accepts these, you can use it directly. Otherwise, add a small wrapper. For example, to use an existing `layouts.site` view with `@yield('title')` and `@yield('content')`, create `resources/views/components/layouts/website.blade.php`.

```blade
@props(['title'])
@extends('layouts.site')

@section('title', $title)
@section('content')
    {{ $slot }}
@endsection
```

The layout can get the current section from `request()->route('section')` to highlight its navigation link. Choose a layout that works for the section's audience, including signed-out visitors on public pages.

**Choose the layout.** In the dashboard, add or edit a Documentation section. Under **Section navigation**, set **Page layout** to **Main website**. To use `/docs`, set the slug to `docs`, click **Edit section prefix** and clear the prefix field. Choose the audience and save. Pass the Documentation section model to your site's navigation as `$docs` and link to its current URL.

```blade
<a href="{{ route('anslet.sections.show', $docs) }}">Documentation</a>
```

On the web, the page layout applies to the section, folders, search results and direct article links. **Show on web** controls whether the section appears in Anslet’s menu elsewhere. Anslet Desktop, the dashboard, management pages and editors always use Anslet’s layout.

Existing sections keep **Anslet (default)**. The layout selector appears only when the application has a usable component for a supported section type. If a saved key or its component disappears, readers get the standalone layout. Select **Anslet (default)** to switch back explicitly.

**Match your theme.** Reader styles are scoped to `.anslet`. The reader inherits your font and colour scheme. Links and buttons use Anslet's branding unless you override them. For a sticky site header, set its height so the documentation tree stays below it.

```css
main {
    --anslet-accent: #087567;
    --anslet-primary: #087567;
    --anslet-on-primary: white;
    --anslet-radius: 8px;
    --anslet-header-offset: 64px;
}
```

You can also set `--anslet-background`, `--anslet-text`, `--anslet-muted` and `--anslet-border`. To target one reader type, use `.anslet[data-section="documentation"]` or replace `documentation` with `knowledge_base` or `faq`. No additional frontend build is required.

### Account menu

With host-managed profiles, **Profile** opens your application's `/profile` page by default. With [Anslet profiles](#support-profiles), users edit their support identity in **Settings** and the separate Profile link is hidden. The back link uses your app's name from `config('app.name')` and defaults to `/`. Set a path or full URL under `header` in `config/anslet.php` to change either host link.

```php
'header' => [
    'profile_url' => '/account/profile',
    'back_url' => '/dashboard',
],
```

Every signed-in user can open [Settings](#personal-themes). Only administrators see the **App settings** tab, the dashboard and [Branding](#branding). Administrators who can [manage roles](#manage-roles) also see **Roles**.

**Display mode** controls Light, Dark or System in this browser. System follows the device setting. If your app uses Flux on the same origin, both menus share the display mode.

### Personal themes

Run `php artisan migrate` after upgrading and refresh cached routes. Open **Settings** from the avatar menu. Under **Your theme**, select a card to preview it, then choose **Save theme**. Choose **Default** to restore the original appearance.

Ocean and Lilac change the header and navigation backgrounds. Grove and Rose also change the main panel and text colours. Paper uses warm colours and a serif font. Each theme works in light and dark mode.

The theme follows your signed-in account across browsers and Anslet Desktop. It applies to pages using the Anslet layout. Other accounts, guest views, [host layouts](#host-layouts) and shared branding stay unchanged.

### Desktop sign-in

Run `php artisan migrate`, set `ANSLET_DESKTOP_ENABLED=true` and check that `APP_URL` matches your HTTPS origin. Refresh cached routes and configuration. The host must use Laravel's session guard with a user provider, a persistent cache with atomic locks, and the same session and cache stores across workers. Return users to Laravel's intended URL after all login and enrolment steps.

In Anslet Desktop, add your support root (for example, `https://example.com/anslet`) and choose **Sign in with browser**. Sign in on the host, check the account and installation, and choose **Connect desktop**. Approve only requests you started on this computer.

Desktop connections have no scheduled expiry. Choose **Sign out** in connection settings to disconnect one installation or **Connected devices** in your browser's avatar menu to revoke access remotely. Signing out of the browser leaves the desktop connected. Changes to account security can invalidate access. If the support root has no sections available to you, the desktop confirms your connection and lets you check again.

Desktop can show native alerts for @mentions, direct messages, ticket assignments and replies, replies in followed forum topics, and system updates published by the app or an incoming webhook. The connection settings control notifications, sound and message previews. Opening an alert uses that installation's account.

With [live channels](#live-channels) enabled, a private WebSocket signal prompts Desktop to check for new activity. The signal contains no message content. The host rechecks visibility and read status on each request. Desktop falls back to polling every 30 seconds. Use a persistent Laravel cache with support for atomic locks, shared across all web and queue workers. The cache keeps up to 50 event references per connected account for an hour. Desktop starts with new activity at sign-in or launch.

By default any signed-in user can connect when the feature is enabled. Existing section permissions and gates still apply. Define `anslet.connect-desktop` to restrict eligibility. Hosts with extra account session checks should configure [session version tracking](docs/development/architecture.md#desktop-sign-in).

Use `@ansletDesktop … @endansletDesktop` in Blade to show content only for requests authenticated through Anslet Desktop. The default Anslet layout also adds the `desktop` class to `<html>` on those requests, so you can scope CSS with `html.desktop`.

### Agent connections (MCP)

Anslet includes an optional [Laravel MCP](https://laravel.com/docs/13.x/mcp) server. Agents connect using Streamable HTTP and [OAuth](https://modelcontextprotocol.io/specification/latest/basic/authorization). Use a client that supports dynamic client registration and PKCE with S256. The agent handles registration and credentials automatically.

**Enable the server**

Set `ANSLET_MCP_ENABLED=true` and set `APP_URL` to the host's public HTTPS origin. Run `php artisan migrate`, refresh cached configuration and routes, then run `php artisan anslet:doctor`. Forward the original scheme, host and `Authorization` header through any proxy. The host's login flow should return the user to Laravel's intended URL. Local development can use HTTP on localhost or a loopback IP.

**Connect an agent**

1. In the agent, add a remote MCP server and choose OAuth. Enter the server URL, by default `https://your-app.example/anslet/api/mcp`. It follows `base_url`. You can find it in Anslet under your avatar → **Agent connections**.
2. Sign in to Anslet when the agent opens your browser. Check the account and return address. Anyone can register an agent name. Choose **Deny** if you don't recognise the request.
3. Choose a lifetime of 7, 30 or 90 days and select access for each section. Every section starts at **No access**. For example, a support assistant can read the product manual and respond to tickets in Billing while having no access to a second inbox.
4. Choose **Allow access** to return to the agent. Ask it to call `list-sections` to check the connection.

| Access in a section | What the agent can do |
| --- | --- |
| Read only | Read published articles or FAQs. In a ticket section, read conversations you can see as staff, including the shared inbox and eligible closed history. Reading leaves unread counts alone. |
| Write articles | Also read, create and edit drafts you manage in a knowledge base or documentation section. Authors manage their own drafts. Admins manage all drafts. Review and publish in Anslet. |
| Respond to tickets | Also send customer-visible replies as you on open tickets assigned to you. [Ticket email](docs/development/ticket-email.md) applies. Claim or transfer tickets in Anslet. |

In **Agent connections**, review what you shared, when each connection was last used and when it expires. **Revoke** stops further requests and token refreshes. To change permissions, revoke the connection and reconnect from the agent. [Review how support data is shared](docs/compliance/README.md#agent-connections) before connecting a third party.

**Who can connect.** Administrators, article authors and ticket agents qualify by default when they have a supported section. A customer who can only post tickets cannot connect. To choose a different group, such as your application's moderators, define `anslet.connect-mcp` in your service provider. This replaces the eligibility check for everyone, including administrators. Section access, authorship and ticket rules still apply on every request.

```php
use Illuminate\Support\Facades\Gate;

Gate::define('anslet.connect-mcp', fn ($user) => $user->can('moderate-support'));
```

Use an ability defined by your application. The [integration guide](docs/development/architecture.md#agent-connections) covers authentication, tools and stale edits.

### Root redirect

Run `php artisan migrate` after upgrading. As an administrator, open the avatar menu and choose **Settings → App settings**. Under **Root redirect**, choose where visitors go when they open your support root (`/anslet` by default), then click **Save changes**.

- **First available section** follows dashboard order and skips sections the visitor can’t access. This is the default.
- **A specific section** stays selected across renames, slug changes and reordering. If the visitor can’t open it, Anslet uses their first available section.
- **Uncheck the redirect** to let your application handle the root URL. You can register your own page in `routes/web.php`. If no route matches, Laravel returns a 404. Direct section links keep working.

When the redirect is enabled and no section is available, guests go to sign-in, administrators go to the dashboard and other users receive a 403 response.

For example, with the redirect off, your application can serve a custom help page.

```php
Route::view('/anslet', 'support.index')->name('support.index');
```

An explicit host route at that URL takes precedence. Remove it to use Anslet’s redirect again. If you cache routes, rebuild the cache when upgrading or editing your host routes. Changing the setting itself takes effect on the next request.

### Branding

Run `php artisan migrate` after upgrading. As an administrator, open your avatar menu and choose **Branding**. Enter the app title and choose colours for primary buttons, links and icons in light and dark mode. Use the colour pickers or paste six-digit hex codes. **Save changes** applies the branding to the dashboard and standalone reader pages. [Host layouts](#host-layouts) supply their own header and can override the reader colours. The back link keeps your host application's name.

Upload a JPG, PNG or WebP logo up to 2 MB and 4096 × 4096 pixels. The logo is stored in the host database and visible to anyone with its image URL, including guests on public pages. Select **Remove logo** and save to restore the Anslet mark.

### Support profiles

New installations use **Anslet** profiles by default. Run `php artisan migrate` to create the profile table. These are the defaults in `config/anslet.php`.

```php
'profile' => [
    'driver' => 'anslet',
    'required' => true,
    'avatar_disk' => 'local',
],
```

**Anslet** shows **Support profile** above **Your theme** in Personal settings. Enter a display name and a unique handle, optionally upload or remove an avatar, then choose **Save profile**. Profile and theme changes save independently. Older links to `/anslet/account/profile` redirect to `/anslet/account/settings` under the configured `base_url`.

Anslet stores the display name and handle in `anslet_profiles` and avatars in `anslet/avatars` on a private Laravel disk. Handles accept up to 30 ASCII letters, digits or underscores. Anslet stores `@Sam_42` as `sam_42`. The menu, conversations and [article bylines](docs/development/knowledge-base.md#configure-authors) use the separate identity. Switching drivers leaves both sets of profile data in place. Anslet never copies the host's details into a support profile.

**Upgrading an existing site.** Anslet respects an explicit `profile.driver` and keeps existing field mappings. Sites with `profile.host` mappings and no explicit driver continue to use host profiles. If you relied on the old default without configuring a driver or any mappings, set `profile.driver` to `host` before upgrading to keep using your site's profiles.

With **Host** profiles, your app handles editing and handle uniqueness at `header.profile_url`. Anslet reads `name` and `handle` from the signed-in user and detects the avatar URL. Map other attributes, accessors or relationships under `profile.host` as needed.

```php
'profile' => [
    'driver' => 'host',
    'host' => [
        'display_name' => 'profile.nickname',
        'handle' => 'username',
        'avatar' => 'profile.photo_url',
    ],
],
```

If the host avatar URL requires a browser login, set `desktop.avatar_action` in `config/anslet.php` to a controller action such as `[App\Http\Controllers\ProfileController::class, 'avatar']`. Anslet uses it for the connected user's own photo under `account/desktop/avatar`. The action must serve only the authenticated user's image. Ignore request parameters for user IDs and file paths. The original account routes keep their browser login requirements.

In both modes, signed-in users who lack a display name or handle see a prompt when they visit a forum or a channel that allows or contains member messages. **Open personal settings** takes users to the Anslet editor and saving returns them to the section. With host profiles, **Go to profile** opens the configured site profile page. Set `profile.required` to `false` to allow partial profiles and show **Not now**. Avatars are always optional.

To further restrict [forums](#forums) and [channels](#channels), define `anslet.view-section` in your application's `AppServiceProvider::boot`. This example allows invited testers through the host check for one forum. All other forums and channels stay admin-only.

```php
use Anslet\Models\Section;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

Gate::define('anslet.view-section', fn (User $user, Section $section) =>
    $section->slug === 'beta-forum' && $user->is_beta_tester
);
```

## Usage

Sign in as an administrator and visit `/anslet/dashboard`. Choose a type under **Add section**. The section list changes to a form where you can enter a name, optionally set a slug and choose an [audience](#give-readers-access). Click **Save** to create the section or **Cancel** to return to the list. You can create multiple sections of each type except **Support Home**.

Run `php artisan migrate` after upgrading to enable custom icons. Under **Icon and colour**, click **Change** when adding or editing a section. Search Font Awesome Free by name or keyword, choose an icon and pick a preset or custom colour. Click **Apply**, then save the form. **Use defaults** restores the section type’s icon and colour. Each section keeps its own choices.

Leave **Section slug** blank to generate it from the name, or enter a unique slug such as `guides`. By default this opens at `/anslet/guides`. Click **Edit section prefix** to replace `/anslet` with a path such as `/help` or clear the field to use `/guides`. **Use default prefix** returns the section to the configured `base_url`. Anslet checks the resulting path against application routes and other sections when you save. Update any hard-coded links after a change.

Run `php artisan migrate` after upgrading. Each existing section starts with its web menu setting copied to Desktop. Under **Section navigation**, you can then change the two independently. New sections start with both switches on.

- **Show on web** lists the link in the web menu. When off, only admins see a dimmed link.
- **Show on desktop** lists the link in [Anslet Desktop](#desktop-sign-in), even if the web link is off. Turning it off removes the desktop link for everyone, including admins. The sidebar starts expanded. Use the button at the top of the sidebar to switch between names and icons or icons alone. Desktop remembers each user’s choice on that device. Your avatar and notification bell stay at the bottom of the sidebar in both views.
- **Show on mobile** is disabled for now. Mobile browsers use the web settings.
- **Menu on this section’s pages (web only)** controls the entire web menu. With [host layouts](#host-layouts), this applies to standalone Anslet pages. **Full** shows icons and names, **Collapsed** shows icons and **Hidden** removes the menu. Documentation defaults to Collapsed and retains its own contents tree in every mode. Other sections default to Full. On small screens, swipe the menu row below the header to see more sections.

Direct links, Support Home and the [root redirect](#root-redirect) still follow the section’s audience. Setting **Access** to **Hidden** keeps the section out of both menus and restricts it to admins.

In the full sidebar, select **Sections**, **[Channels](#channels)** or **[Direct Messages](#direct-messages)** to collapse or expand that group. The sidebar remembers each choice and shows the unread total on a collapsed group. Sections and channels follow dashboard order. Direct messages show the most recent conversation first.

Change `base_url` in `config/anslet.php` to move the entry point and sections using the default prefix. Use `route('anslet.home')` for the entry point or `route('anslet.sections.show', $section)` with the section model to follow its current URL. If `dashboard.path` and `base_url` are the same, the dashboard keeps that URL and Anslet skips the `anslet.home` route.

Drag the handle beside a section to change the menu order, or focus the handle and press **↑** or **↓**. Anslet saves the order automatically. **Support Home** stays first, even when hidden.

Use the cog at the end of a row to edit the section's name, slug, display position and access. Lower positions appear first, with ties in creation order. You can change the type of an empty section, except to or from Support Home. Renaming a section keeps its slug unless you edit it too.

To change the dashboard URL, edit `dashboard.path` in `config/anslet.php`. Use the named route in your navigation so the link follows that setting.

```blade
<a href="{{ route('anslet.dashboard') }}">Support dashboard</a>
```

### Support Home

Run `php artisan migrate` after upgrading, then choose **Support Home** on the dashboard. Adding it reserves position 0 and increases every other position by one. Setting it to **Hidden** reserves that slot and excludes Home from the root redirect.

[Support Home](docs/development/support-home.md) automatically shows search, section links, latest guides and published FAQs. Use its settings to change the welcome heading or feature up to three shortcuts. Readers only see items they can open. Home has its own audience. Making it public leaves the other sections’ permissions unchanged.

### Give readers access

Choose **Access** when adding a section or open its settings cog to change the audience. The same options apply to Support Home, FAQs, knowledge bases, documentation, forums and channels. [Support tickets](#support-tickets) have separate posting and agent roles and always keep individual conversations private.

| Access | Who can read and search |
| --- | --- |
| Public | Anyone, including guests |
| Registered users | Anyone signed in to the host application |
| Private | Administrators and users with at least one selected [role](#manage-roles). With no roles selected, only administrators can enter. |
| Hidden (default) | Administrators via the dashboard or direct link. The section stays out of the menu, Support Home and its search results. |

Changing access affects **the entire history**, including older messages, archived topics and replies. Guests can read public content, including participant names and handles. Posting, reacting, following, reporting, mentioning people and viewing notifications require sign-in. Only administrators see drafts or editing tools.

**Upgrading an existing installation.** Run `php artisan migrate`. The migration replaces Active with the section audience. Inactive sections and previously admin-only feeds, forums and channels become Hidden. Old Public settings become Registered users so existing conversations remain behind sign-in. Private role selections are retained. Existing host-controlled sections and inherited Home access keep their previous rules until you choose an audience.

**Optional host restrictions.** The `anslet.read-section` gate can further restrict FAQ, knowledge base and documentation readers. The `anslet.view-section` gate does the same for forums and channels. Neither gate grants additional access to a configured section. A gate requiring a signed-in user will also block guests on Public sections. Accept a nullable user if your rule allows guests, as in this example from the host's `AppServiceProvider::boot`.

```php
use Anslet\Models\Section;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

Gate::define('anslet.read-section', fn (?User $user, Section $section) =>
    $section->slug !== 'billing' || $user?->email_verified_at !== null
);
```

### Visual and Markdown editing

In channels, direct messages, threads, forums and tickets, type Markdown directly into the visual editor. Try `**bold**`, `_italic_`, `~~strikethrough~~`, ``` `code` ``` or `[a link](https://example.com)`. The formatting appears as you finish each shortcut. Select text to open the floating toolbar. Tickets have a toolbar above the text.

To start a list or quote, type `*`, `1.` or `>` followed by a space at the start of a line. **Shift + Enter** continues the list or quote. Press **Shift + Enter** again on the empty line to return to normal text.

Article and FAQ editors have a fixed toolbar and let you switch between **Visual** and **Markdown** to edit the source. All editors use [Milkdown Crepe](https://milkdown.dev/docs/guide/using-crepe) and save Markdown. Character limits include the Markdown syntax. If JavaScript is unavailable, the form still accepts Markdown.

Anslet ships the editor with the package. Host applications need no Node.js installation, frontend build or CDN.

### Support tickets

Run `php artisan migrate` after upgrading. Choose **Support tickets** under **Add section**. Select at least one [role](#manage-roles) for posting and a different role for agents. Someone with both roles acts only as an agent. Dashboard admins are always agents. The optional `anslet.view-section` gate can further restrict access for other users.

| Who | What they can do |
| --- | --- |
| Poster | Choose **New ticket**, enter a title and message, and submit. Follow the conversation in **My tickets**. Only the poster can reopen a ticket from **Closed tickets**. |
| Agent | Open a ticket in **Inbox** to mark it read for yourself. Choose **Assign to me** to remove it from every inbox and move it to **My tickets**. You can now reply or close it. Your closed assignments stay in **Closed tickets**. |
| Admin | Claim and handle your own tickets. See all open assignments under **Assigned tickets** and all closed conversations under **Closed tickets**. Filter either list by agent. Open a ticket to **Reassign** it or **Return to Inbox**. Only the assigned agent and poster can reply or close an assigned ticket. |

New and reopened tickets go to every agent’s inbox, including their conversation history. Once claimed, only the poster, assigned agent and admins can read them. The poster can reply or close a ticket even before an agent claims it. A ticket closed before assignment remains visible to its poster and admins.

**Changing agents.** Admins can also choose **Assign to agent** on an unclaimed ticket. The picker lists eligible agents and admins for that section. A transfer marks the conversation unread for the new agent. Returning a ticket to the Inbox makes the full history available to every agent again.

If an agent loses access, their open tickets automatically return to the Inbox. Closed tickets keep their original assignment. Anslet checks access when you remove a role or change section settings. For changes made outside Anslet, it also checks when someone opens **Inbox** or **Assigned tickets** and during the scheduled task.

**Automatic closure.** Set the inactivity period per section (default 7 days, minimum 2). Posting, replying, changing the assignment, returning a ticket to the Inbox or reopening starts a new countdown. Reading has no effect. A system message warns participants one day before closure, including for unassigned tickets.

Keep the host’s Laravel scheduler running. Anslet registers `anslet:tickets:close-inactive` every five minutes. Check `php artisan schedule:list` to confirm registration. If the scheduler misses a warning, it gives the poster a full day from the delayed warning before closing the ticket.

#### Ticket email

Ticket email starts off. Follow the [ticket email installation guide](docs/development/ticket-email.md) to connect your existing Laravel mailer and choose an incoming route. The package includes a [Cloudflare Email Worker](resources/cloudflare/ticket-replies/README.md), a [signed webhook](docs/development/ticket-email.md#signed-webhook) and a [PHP service](docs/development/ticket-email.md#php-service).

Once configured, enable customer emails on each participating section and enter the acknowledgement message with your service level. Only the customer receives the acknowledgement, assignments, agent replies and one-day warning. An email reply to a closed ticket reopens it and shares the conversation with every agent in the Inbox.

### Forums

Run `php artisan migrate` after upgrading. Choose **Forum** when adding a section, or open its settings cog. Each forum has its own audience and topic creation rule.

Turn on **Allow users to create topics** to let members start discussions. With it off, only admins can start topics. Any signed-in reader who meets the [profile requirements](#support-profiles) can reply to open topics.

Select **New topic** and enter a title and opening message. Opening messages and replies, including existing history, display Markdown. Raw HTML appears as text and images show their descriptions. Admins can pin a topic, make it **Read-only** or archive it at creation or later under **Manage topic**. Pinned topics appear first, then other topics in order of latest activity. Read-only topics stay in the active list. Archived topics move to **Archived**. Both remain readable with replies closed for everyone. **Restore topic** preserves pin and read-only settings.

Open a topic to read the latest 50 messages in chronological order or follow **Older messages** for earlier replies. Open conversations check for new messages every five seconds while the page is visible. With JavaScript disabled, submit replies normally and refresh for updates.

| Action | How it works |
| --- | --- |
| Follow a topic | Choose **Follow** in a topic to add it to **Following**. The sections menu counts followed topics with unread messages. These are in-app notifications only. Use **Unfollow** to stop them. |
| Catch up | Each topic shows your own unread message count. Opening the topic or receiving live replies marks messages read through the latest message loaded. Your own posts and hidden messages are excluded. |
| Find a discussion | Search the current list by title or message text. Switch between **Active topics**, **Following** and **Archived** to keep searching with the same phrase. A matching excerpt links to the reply, even on an older page. |
| Mark a solution | The topic starter or an admin can choose **Accept answer** on one visible reply in an active topic. The topic shows **Solved** and the answer appears above the conversation. Accept another reply to replace it, or choose **Unmark answer**. |
| Report a message | Choose **Report** on another member’s message and optionally include a reason. Forum admins can review pending messages under **Reports**, then dismiss the reports or hide the message. |

Admins can also hide or restore a message directly in a topic. Members see a placeholder for a hidden message. Hiding an accepted answer clears the solution. Restoring the message leaves it unmarked. See [forum visibility](docs/compliance/README.md#forum-visibility) for retention details.

### Channels

Choose **Channel** under **Add section** on the dashboard, or use **+** beside **Channels** in the menu. Enter a display name such as `beta-feedback`. Anslet adds the `#` in the menu. New channels start Hidden. Choose an [audience](#give-readers-access) and set **Who can post new messages?** independently.

Choose a preset to fill in the settings. You can then adjust any option without changing the audience.

| Preset | Who can start a message | App updates | Threaded replies | Reactions |
| --- | --- | --- | --- | --- |
| Chat | All signed-in readers | Off | Off | Off |
| Announcements | Admins only | On | Off | On |
| System feed | Nobody | On | Off | Off |
| Mixed | All signed-in readers | On | On | On |

For staff announcements, choose **Admins and selected roles** and select Staff. A posting role only works for people who can already view the channel. **Nobody** prevents everyone, including admins, from starting a message. Signed-in readers can still reply in threads or react to any post if enabled. Replies require a [support profile](#support-profiles) when configured. Turning off an option preserves past messages, replies and reactions.

Members and the app share a chronological timeline. **Updates only** filters a mixed channel to app posts. **All messages** returns to the conversation. Open a thread to discuss a single post. The sidebar hides inaccessible channels, marks private channels with a lock and totals unread posts when collapsed. Opening the filtered view leaves unread member messages alone.

On desktop and the web, **Reply in thread** opens replies to the right of the main chat in channels and direct messages. Drag the divider or focus it and use the left and right arrow keys to resize the panes. Anslet remembers the split on this device. Narrow windows show just the thread. Close it to return to the original message.

Send updates from [Laravel application code](#publish-system-updates) or give another app a [Slack-compatible incoming webhook](#incoming-webhooks).

Messages support Markdown, including lists, block quotes, links and fenced code blocks. Line breaks are preserved. Raw HTML displays as text and images show their descriptions without loading the files. Choose **Send** to post up to 5,000 characters. On desktop, **Enter** sends and **Shift + Enter** starts a new line. The latest 50 posts load first. Choose **Older messages** to read back and **Latest** to return. By default, the latest page checks for posts every five seconds while visible. Hosts can [enable live channels](#live-channels). Without JavaScript, use **Send** and refresh to see replies.

**Upgrading existing installations.** Run `php artisan migrate` with channel writes paused. Existing Chat and System feed sections become channels with the same IDs, URLs, audiences, history, mentions, thread links and publishing keys. Chats retain signed-in posting. Feeds retain app-only posting and their individual interaction settings. Update host code that checks `SectionType::Chat` or `SectionType::SystemFeed` to use `SectionType::Channel`. If host gates distinguish those groups, use the section ID or slug to keep the distinction. The migration blocks rollback when an older version cannot represent the current settings or history.

### Direct Messages

Run `php artisan migrate` after upgrading. Choose **Direct Messages** under **Add section** on the dashboard. Set **Access** to **Registered users** or choose **Private** and select roles. New sections start **Hidden**. Both people must be signed in to use the section and meet its access rules, including the optional `anslet.view-section` gate. Only participants can read their conversation, even when someone else is an administrator.

Open **Direct Messages** below **Channels** and search by display name or handle. Select a person to open the conversation. The menu uses [support profiles](#support-profiles) and shows initials when a photo is unavailable. With optional profiles, each person still needs a name or handle.

**Days to keep people in the menu** defaults to 30 days and accepts 1 to 3,650. Sending or receiving a message moves that person to the top and restarts the period. Reading messages leaves the period unchanged. Search for someone to reopen older history. Changing this setting only affects the menu.

Choose **Reply in thread** under a message to keep follow-up replies together. A reply moves the conversation to the top of the menu and counts as unread until you open its thread. Use **Unread replies** to jump to the first unread thread, including one on an older page. The menu shows counts beside each person and a total when collapsed.

Choose **Add reaction** on a message or reply to search emoji, browse categories or choose a skin tone. **All variations** includes mixed skin tones. Select a reaction again to remove yours. The palette loads from the host application when you open it. **Allow emoji reactions** and **Allow replies in threads** are independent section settings, both on by default. Turning either off leaves existing reactions or threads visible.

Direct messages use the same [live connection](#live-channels) as channels. When enabled, messages, replies, reactions and menu counts update immediately. Typing indicators appear only in the conversation or thread you have open. Without a live connection, the visible conversation checks for changes every five seconds. The menu also checks for recent contacts and unread counts every 30 seconds. Direct messages stay out of channels, mentions and Support Home search.

### Live channels

Enable WebSockets to deliver channel messages, direct messages, app updates, thread replies, reaction counts and unread badges to signed-in readers. Anslet includes Laravel Echo and its browser dependencies. Hosts can use the existing Laravel broadcast connection without a frontend build or a separate queue worker.

#### Laravel Cloud

1. In the **host application**, run `composer require laravel/reverb` if Reverb is not already installed. Include this dependency in the host's production deployment.
2. In [Laravel Cloud WebSockets](https://laravel.com/cloud/docs/resources/websockets), create or choose a WebSocket cluster. Attach a WebSocket application to the environment. Use a separate WebSocket application for each isolated environment. Cloud manages the server and supplies the `REVERB_*` connection variables.
3. Set the following environment variables and redeploy. If the host already uses Reverb as the default broadcaster, only the Anslet flag needs to change.

```dotenv
BROADCAST_CONNECTION=reverb
ANSLET_REALTIME_ENABLED=true
```

Open the same channel in two signed-in sessions. Type in one, then send a message. The other session should show animated dots followed by the message. If your site restricts outgoing browser connections, allow the cluster's secure WebSocket origin in `connect-src`. Cloud runs Reverb for you. For local development, use your local Reverb credentials and run `php artisan reverb:start` alongside the host.

#### Configuration

The `realtime` block in [config/anslet.php](config/anslet.php) reads these environment variables. Existing published configurations inherit the defaults.

| Variable | Default | Effect |
| --- | --- | --- |
| `ANSLET_REALTIME_ENABLED` | `false` | Use the host's default broadcaster. Set to `false` to return to polling without changing other host features. |
| `ANSLET_REALTIME_TYPING` | `true` | Show who is typing in the current channel, direct conversation or thread. The indicator clears on send or after three seconds without a signal. |
| `ANSLET_REALTIME_PRESENCE` | `false` | Show the number of connected readers in the channel. Expand the count to see their support names. |

Typing and presence only apply when live channels are enabled. Typing signals are throttled and contain no draft text. The dots stay still when the reader prefers reduced motion. Presence is limited to channels and includes connected readers viewing the latest timeline or an open thread, including the current reader. Opening another page with the channel in the sidebar does not announce presence.

Anslet also recognises Laravel's standard Pusher Channels and Ably connections. Install the corresponding PHP SDK in the host. Enable client events for Pusher typing indicators and the Pusher protocol adapter for Ably. See [Laravel broadcasting](https://laravel.com/php/docs/broadcasting).

#### Fallback and recovery

The latest timeline and open reply forms poll every five seconds until the private subscription succeeds. If the connection drops, Anslet hides typing and presence, resumes polling, and catches up from the last displayed ID when the subscription returns. Guests and hosts without a supported connection keep polling. Older history stays on its selected page. Forum polling is unchanged.

If messages still take five seconds, check the default broadcast connection, Cloud attachment, allowed origins and the signed-in request to `account/realtime/auth` under the configured Anslet prefix. See [access and privacy](docs/compliance/README.md#channel-visibility) for details of the information shared with the provider.

### Mentions and notifications

Run `php artisan migrate` after upgrading. Type `@` in a channel message, a forum opening message or a forum reply. Type part of a display name or handle to narrow the list. Click or tap a person, or use the arrow keys and **Enter** or **Tab**. Press **Escape** to dismiss the list. Typing a full handle such as `@sam_42` also works without JavaScript.

Suggestions use the configured [support profiles](#support-profiles) and include only other people who can access that section and have a handle. Host profiles use the signed-in user's Eloquent model. Keep host handles unique regardless of case. Handles can contain letters, digits and underscores, with dots or hyphens between groups on the host.

Mentions in code and link destinations are ignored. Each person mentioned gets one in-app notification per message. The bell beside the avatar shows the unread count. Open a notification to mark it read and jump to the original message, even in older history. Reading the conversation leaves the bell unchanged. Hidden messages and sections you can no longer access disappear from the bell.

### Publish system updates

Enable **Accept system messages** in [Channel settings](#channels). Choose a unique **Publishing key** such as `product-updates`. Use lowercase letters a–z with single hyphens between words. Changing the display name or URL leaves the key alone. Disabling system messages reserves the key and stops new alerts. Hidden channels can receive updates for administrators to preview.

Publish from application code, including jobs or event listeners.

```php
use Anslet\Facades\Anslet;

Anslet::alert('product-updates', "## New export tools\n\nYou can now export **monthly reports**.");
```

Alerts and threaded replies support Markdown up to 5,000 characters. Use headings, emphasis, lists, links and code blocks. Anslet displays raw HTML as text and shows image descriptions without loading remote images. Existing messages render as Markdown on the next page load.

The method saves and returns a feed entry. Each call creates a new update. For retries, pass a stable third argument such as `eventId: 'release-42'`. Reusing that ID in the same channel returns the original entry. An unknown or disabled key raises `ModelNotFoundException`. Invalid input raises `ValidationException`.

### Incoming webhooks

Use another app’s [Slack incoming webhook](https://docs.slack.dev/messaging/sending-messages-using-incoming-webhooks/) option to post directly to an Anslet channel. The app must accept a custom webhook URL. No Slack account, separate token or queue worker is required.

1. Run `php artisan migrate` after upgrading. Make sure the sending app can reach your Anslet installation over HTTPS.
2. As an administrator, open **Channel settings**. Check the audience, enable **Accept system messages**, enter a publishing key such as `deployments` and save. The key is for [Laravel callers](#publish-system-updates). Keep it out of the sending app.
3. Reopen the settings and choose **Incoming webhooks**. Enter a sender name, choose an icon and colour, then select **Create webhook**.
4. **Copy the URL now** and paste it into the app’s Slack webhook URL field. Anslet shows it once. Each URL grants permission to post to one channel. Give each app its own URL.
5. Send a test notification and check the channel. The **Connected apps** list shows when Anslet last accepted a message from each app.

To send a test notification with curl, set `ANSLET_WEBHOOK_URL` to the copied URL in your local shell.

```bash
curl --fail-with-body "$ANSLET_WEBHOOK_URL" \
  -H 'Content-Type: application/json' \
  --data '{"text":"*Deployment succeeded* · <https://example.test/releases/42|View release>"}'
```

A successful POST returns HTTP 200 with plain text `ok`. Each accepted POST creates a new update, including retries. Readers can use threads and reactions if the channel allows them. Webhook mentions never send notifications.

**Manage access.** Select **Manage** beside an app to edit its name or icon, regenerate a lost URL or revoke the connection. A replacement immediately invalidates the old URL. Turning off **Accept system messages** pauses every webhook and Laravel alert for that channel. Turning it back on restores unrevoked URLs. Earlier posts keep their original sender details.

**Compatibility.** Anslet accepts JSON and form-encoded `payload` JSON. It converts Slack text formatting, legacy attachments, common Block Kit blocks and linked buttons to Markdown. It ignores sender and channel overrides. OAuth installs, Slack bot tokens, `chat.postMessage`, Slack thread IDs and interactive callbacks are outside this integration. See the [request limits and responses](docs/development/architecture.md#incoming-webhooks) and [secret handling guidance](docs/compliance/README.md#incoming-webhooks).

### Manage roles

Run `php artisan migrate` after upgrading. To see **Roles**, a user must pass **both** the [administrator and role manager checks](#configuration). If you already define `anslet.manage-roles`, it continues to decide which administrators can manage roles. Remove that definition to use `role_managers` instead.

Under `roles` in `config/anslet.php`, set `driver` to `custom` (the default) for Anslet-only roles or `spatie` to manage the application's existing roles. **Spatie role changes can grant or revoke access across your application.** Anslet automatically protects the Spatie role configured under `role_managers`. Add other sensitive role names, including any used by your own gates, to `roles.protected_spatie_roles`.

Click your avatar and select **Roles** to create a role, choose a display name, color and icon, or manage users. See the [role guide](docs/development/roles.md) for host requirements, membership filters and the `AnsletRoles` facade.

### Display published FAQs

Create an **FAQ** section named **Billing**. Open it and click **Add FAQ**. If you use a [host layout](#host-layouts), first choose **Manage FAQs** to open the admin list. Enter a question and answer, then click **Save draft**. Back in the FAQ list, expand the question to preview the answer and click **Publish** when it's ready.

Retrieve the section in your controller and pass it to your view as `$section`.

```php
use Anslet\Models\Section;

return view('billing', [
    'section' => Section::where('slug', 'billing')->firstOrFail(),
]);
```

Include the published FAQs in `resources/views/billing.blade.php`.

```blade
@include('anslet::faqs.published', ['section' => $section])
```

The view checks section access and excludes drafts. For a custom layout, check `\Anslet\Http\Middleware\EnsureCanViewSection::allowed($section)` before looping over `$section->publishedFaqs` and render `{{ $faq->question }}` and `{{ $faq->formattedAnswer() }}`.

### Create a knowledge base

Under **Add section**, choose **Knowledge base** for a library of cards or **Documentation** for a [folder tree beside the article](docs/development/knowledge-base.md#read-documentation). Both use the same editor, access options, storage and search settings.

Set the reader audience and choose **Author roles**. Authors must be able to read the section. They can create, edit and publish their own articles. Administrators manage all articles. Leave the author roles empty for an admin-only editorial team.

Open the section and choose **New article**. Use the toolbar or type `/` on an empty line to choose a block. Save a draft or publish the article. **Manage articles** lists your drafts and published articles. Readers can browse folders, search and open published articles immediately.

Choose **Insert image**, drop a file into the editor or paste a screenshot. Anslet [optimizes large images](docs/development/knowledge-base.md#add-images) before uploading them. In **Visual**, drag the lower-right handle to resize an image proportionally. Double-click the image to edit its description.

The defaults store Markdown in the database and use Scout's database engine. To use a private Laravel disk, set the following environment variables and configure the external Scout engine in your application.

```dotenv
ANSLET_KNOWLEDGE_BASE_DRIVER=disk
ANSLET_KNOWLEDGE_BASE_DISK=s3
ANSLET_SCOUT_DRIVER=meilisearch
```

**Upgrading from repository-based guides** — run `php artisan migrate`. Anslet keeps the last indexed articles, folders, images and URLs. It no longer reads files from your repository. See the [storage migration steps](docs/development/knowledge-base.md#upgrade-or-move-existing-articles) before changing drivers.

## Documentation

See the [knowledge base guide](docs/development/knowledge-base.md) for article permissions, private disks, Scout and rendering articles in your application. The [configuration file](config/anslet.php) lists all available settings.

<a name="develop-the-package"></a>

## Testing

Run the PHP suite with Composer and the browser logic tests with Node.js 22 or newer.

```bash
composer test
npm test
```

To rebuild the bundled editor and live channel client, run `npm ci` followed by `npm run build`.

## Contributing

Found a bug? [Open an issue](https://github.com/jbxonline/anslet/issues) with your PHP and Laravel versions and the steps to reproduce it.

## Credits

- [jbxonline](https://github.com/jbxonline)
- [All contributors](https://github.com/jbxonline/anslet/graphs/contributors)

## License

Anslet is available under the [MIT license](LICENSE.md).

Milkdown Crepe and its bundled dependencies retain their [own licenses](resources/dist/LICENCES.txt).
