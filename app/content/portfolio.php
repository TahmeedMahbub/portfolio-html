<?php
/**
 * Portfolio content: the single source of truth for everything the public
 * site shows. (Formerly data/content.js.) Edit this file to change content;
 * the templates in app/views/portfolio render it.
 *
 * Plain-text values are HTML-escaped on output. The only exceptions are
 * the keys named `quote` / `text` documented below, which allow inline <em>.
 */

return [

    /* ---------------------------------------------------------------------
     * site: global metadata, navigation & shell content
     * ------------------------------------------------------------------ */
    'site' => [
        'name' => 'Tahmeed Mahbub',
        // Status shown in the top status bar and overview tag row.
        'status' => [
            'label'      => 'Available',
            'timeZone'   => 'Asia/Dhaka',
            'timeSuffix' => 'Dhaka, BD',
        ],
        // Sidebar "Get in touch" button.
        'cta' => [
            'label' => 'Get in touch',
            'href'  => 'mailto:tahmeedmahbub@gmail.com',
        ],
    ],

    // SEO metadata (canonical/OG URLs are built from APP_URL).
    'seo' => [
        'title'       => 'Tahmeed Mahbub — Software Engineer & Systems Builder',
        'description' => 'Tahmeed Mahbub — Software Engineer specializing in business automation, internal tools, and SaaS products. Building systems that remove friction and create leverage.',
        'keywords'    => 'Tahmeed Mahbub, software engineer, PHP developer, Laravel developer, business automation, internal tools, SaaS, workflow automation, Dhaka, Bangladesh',
        'author'      => 'Tahmeed Mahbub',
        'ogDescription' => 'Building automation systems, internal tools, and SaaS products that solve real business problems.',
        'ogImage'     => 'assets/og-image.png',
        'themeColor'  => '#0A0A0B',
        'email'       => 'tahmeedmahbub@gmail.com',
        'sameAs'      => ['https://github.com/TahmeedMahbub', 'https://linkedin.com/in/tahmeedmahbub'],
        'knowsAbout'  => ['Business Automation', 'Internal Tools', 'SaaS Product Development', 'PHP', 'Laravel', 'Workflow Optimization'],
    ],

    // Sidebar navigation: order defines section order in the page.
    // `id` must match a section id; `label` is the visible text.
    'navItems' => [
        ['id' => 'overview', 'label' => 'Overview'],
        ['id' => 'domains', 'label' => 'What I Build'],
        ['id' => 'projects', 'label' => 'Projects'],
        ['id' => 'principles', 'label' => 'Principles'],
        // ['id' => 'building', 'label' => 'Building'],
        ['id' => 'now', 'label' => 'Present Focus'],
        ['id' => 'impact', 'label' => 'Impact'],
        ['id' => 'toolkit', 'label' => 'Toolkit'],
        ['id' => 'contact', 'label' => 'Contact'],
    ],

    // Condensed navigation shown on mobile (bottom bar).
    'mobileNavItems' => [
        ['id' => 'overview', 'label' => 'Overview'],
        ['id' => 'projects', 'label' => 'Projects'],
        ['id' => 'building', 'label' => 'Building'],
        ['id' => 'impact', 'label' => 'Impact'],
        ['id' => 'contact', 'label' => 'Contact'],
    ],

    // Which sections are rendered, in page order (why/building are hidden,
    // as they were in the HTML version).
    'sections' => ['overview', 'domains', 'projects', 'principles', 'now', 'impact', 'toolkit', 'contact'],

    /* ---------------------------------------------------------------------
     * overview: hero section
     * ------------------------------------------------------------------ */
    'overview' => [
        'tag'         => 'Portfolio.v4',
        'statusLabel' => 'Available',
        'name'        => 'Tahmeed Mahbub',
        'role'        => 'Software Engineer & Systems Builder',
        'philosophy'  => 'I build software that solves real business problems — automation systems, internal tools, and products that take friction out of how a business runs day to day.',
        'stats' => [
            ['value' => '4+', 'label' => 'Years building'],
            ['value' => '12+', 'label' => 'Projects shipped'],
            ['value' => '5+', 'label' => 'Live systems'],
        ],
        'config' => [
            'filename' => 'tahmeed.config',
            'lines' => [
                ['key' => 'role', 'value' => 'Software Engineer'],
                ['key' => 'exp', 'value' => '4+ years'],
                ['key' => 'focus', 'value' => 'Automation · SaaS · AI'],
                ['key' => 'location', 'value' => 'Dhaka, Bangladesh'],
                ['key' => 'status', 'value' => 'Building · Available'],
            ],
            'badges' => ['Builder', 'Product-minded', 'Systems thinker'],
        ],
    ],

    /* ---------------------------------------------------------------------
     * why: "Why I Build" (`quote` allows inline <em>)
     * ------------------------------------------------------------------ */
    'why' => [
        'label' => 'Why I Build',
        'title' => 'The reason behind the systems',
        'quote' => "Most businesses don't lose time to big problems — they lose it to <em>small, repeated friction</em> nobody stops to fix. I like finding that friction and replacing it with systems that quietly handle it in the background. There's a specific satisfaction in watching a process that used to eat someone's afternoon run on its own in seconds.",
        'cite'  => '— What keeps me building',
    ],

    /* ---------------------------------------------------------------------
     * domains: "What I Build"
     * ------------------------------------------------------------------ */
    'domains' => [
        'label' => 'What I Build',
        'title' => 'Problem domains I specialize in',
        'description' => "I don't specialize in technologies — I specialize in problems. The stack follows the problem, not the other way around.",
        'items' => [
            ['number' => '01', 'title' => 'Business Automation', 'description' => 'Eliminating manual, repetitive operations. If a human is doing it on a schedule, software should do it better.'],
            ['number' => '02', 'title' => 'Internal Tools', 'description' => 'Software built for the team using it, not for show. Functional, fast, and tailored to real workflows.'],
            ['number' => '03', 'title' => 'Order & Inventory Systems', 'description' => 'Full-cycle commerce operations — from intake to fulfillment, tracked and automated end-to-end.'],
            ['number' => '04', 'title' => 'Workflow Optimization', 'description' => 'Reducing friction in how teams collaborate and operate. Systems that get out of the way.'],
            ['number' => '05', 'title' => 'AI-Assisted Development', 'description' => 'Using language models as leverage to ship faster, document better, and solve harder problems.'],
            ['number' => '06', 'title' => 'SaaS Product Development', 'description' => 'Building standalone, sellable systems from scratch — product thinking baked in from day one.'],
        ],
    ],

    /* ---------------------------------------------------------------------
     * principles
     * ------------------------------------------------------------------ */
    'principles' => [
        'label' => 'Principles',
        'title' => 'How I think about building',
        'description' => 'A few rules I keep coming back to. They shape every system I ship.',
        'items' => [
            ['number' => '01', 'title' => 'Build for the people using it', 'description' => 'Software should fit the workflow that already exists, not force a new one onto the team.'],
            ['number' => '02', 'title' => 'Prefer simple over clever', 'description' => 'Clever breaks at 2am. Simple systems are the ones still running a year later.'],
            ['number' => '03', 'title' => 'Automate the repeatable', 'description' => "If a task happens on a schedule, it shouldn't depend on someone remembering to do it."],
            ['number' => '04', 'title' => 'Measure what actually changes', 'description' => 'Success is hours saved and errors removed — not lines of code or tech choices.'],
            ['number' => '05', 'title' => 'Ship, then sharpen', 'description' => 'A working system in production teaches more than a perfect one stuck in planning.'],
        ],
    ],

    /* ---------------------------------------------------------------------
     * projects
     *   status: 'shipped' | 'in-progress'  (drives the colored bar + badge)
     *   demoUrl / downloadUrl: '' or omitted hides that button
     *   downloadButtonName: label for the download button (default 'Download')
     * ------------------------------------------------------------------ */
    'projects' => [
        'label' => 'Featured Projects',
        'title' => "What I've built that matters",
        'description' => 'Not portfolios of pretty UIs. Systems that changed how businesses operate.',
        'items' => [
            [
                'title' => 'Hishabiz',
                'status' => 'shipped',
                'problem' => 'Small businesses tracked sales, purchases, stock, and due payments using notebooks and spreadsheets — leading to inaccurate records and poor business visibility.',
                'solution' => 'Built a multi-tenant SaaS platform with sales, purchases, inventory tracking, due management, cashbook, reporting, and bilingual support for SME owners.',
                'outcome' => 'Centralized daily operations, reduced manual bookkeeping, improved stock accuracy, and provided real-time business insights from any device.',
                'technologies' => ['PHP', 'Laravel', 'MySQL', 'Materialize CSS', 'JavaScript', 'Email'],
                'demoUrl' => 'https://hishabiz.com',
            ],
            [
                'title' => 'LifeBook',
                'status' => 'shipped',
                'problem' => 'Many people start self-improvement journeys with motivation but fail to maintain momentum due to lack of structure, accountability, and feedback.',
                'solution' => 'Built a full-featured personal growth platform featuring AI-powered mentors, gamified challenges, XP systems, achievements, notifications, and analytics.',
                'outcome' => 'Transformed personal development into an engaging experience that rewards consistency and promotes long-term habit formation.',
                'technologies' => ['PHP', 'Laravel', 'MySQL', 'jQuery', 'OneSignal'],
                'downloadUrl' => './files/LifeBook.apk',
                'downloadButtonName' => 'Download APK',
            ],
            // [
            //     'title' => 'Inventory & Supply Chain Tool',
            //     'status' => 'shipped',
            //     'problem' => 'Manual stock tracking led to over-ordering, stockouts, and no visibility into supplier performance.',
            //     'solution' => 'Built a centralized inventory system with low-stock alerts, supplier tracking, purchase order generation, and trend analytics.',
            //     'outcome' => 'Reduced overstock by 35%. Procurement decisions now backed by data, not guesswork.',
            //     'technologies' => ['PHP', 'Laravel', 'MySQL', 'Alpine.js', 'Tailwind CSS'],
            //     'demoUrl' => '#',
            //     'downloadUrl' => '#',
            //     'downloadButtonName' => 'Download Tool',
            // ],
        ],
    ],

    // Maps a project `status` to its badge label + CSS variant.
    'projectStatusMeta' => [
        'shipped'     => ['label' => 'Shipped', 'badge' => 'badge-success'],
        'in-progress' => ['label' => 'In Progress', 'badge' => 'badge-warning'],
    ],

    /* ---------------------------------------------------------------------
     * building: public roadmap (currently hidden)
     * ------------------------------------------------------------------ */
    'building' => [
        'label' => 'Currently Building',
        'title' => 'Public roadmap',
        'description' => "What I'm working on when I'm not working for clients. Always building something.",
        'columns' => [
            ['status' => 'in-progress', 'label' => 'In Progress', 'dot' => 'inprogress'],
            ['status' => 'next', 'label' => 'Next Up', 'dot' => 'next'],
            ['status' => 'idea', 'label' => 'Idea Queue', 'dot' => 'idea'],
        ],
        'items' => [
            ['status' => 'in-progress', 'category' => 'Product', 'title' => 'LifeBook', 'description' => 'A personal operating system for goals, habits, and work — built for builders.'],
            ['status' => 'next', 'category' => 'Open Source', 'title' => 'Automation Toolkit', 'description' => 'Reusable workflow components and integrations for Laravel-based internal tools.'],
            ['status' => 'idea', 'category' => 'AI', 'title' => 'AI Assistant for SMEs', 'description' => 'Natural language interface for small business operations — query your data, trigger workflows.'],
        ],
    ],

    // Maps a roadmap card `category` to its badge CSS variant.
    'categoryBadge' => [
        'Product'     => 'badge-warning',
        'Open Source' => 'badge-default',
        'AI'          => 'badge-accent',
    ],

    /* ---------------------------------------------------------------------
     * now: current focus
     * ------------------------------------------------------------------ */
    'now' => [
        'label' => 'Now',
        'title' => "What I'm focused on right now",
        'description' => 'A snapshot of where my attention is this season — updated as things change.',
        'items' => [
            ['category' => 'Building', 'title' => 'ERP Systems', 'description' => 'Building comprehensive ERP systems for businesses of all sizes.'],
            ['category' => 'Learning', 'title' => 'Next.js & TypeScript', 'description' => 'Extending past Laravel into full-stack JavaScript products.'],
            ['category' => 'Exploring', 'title' => 'AI-Assisted Development', 'description' => 'Using language models as real leverage in day-to-day shipping.'],
            ['category' => 'Thinking About', 'title' => 'Automation for SMEs', 'description' => 'How small businesses can automate operations without a tech team.'],
        ],
    ],

    /* ---------------------------------------------------------------------
     * impact: metrics + closing quote (`quote.text` allows inline <em>)
     * ------------------------------------------------------------------ */
    'impact' => [
        'label' => 'Impact',
        'title' => 'Outcomes over outputs',
        'description' => 'I measure success by what changes after the software ships. Not lines of code. Not technology choices.',
        'metrics' => [
            ['value' => '~60%', 'title' => 'Faster Operations', 'description' => 'Less time spent processing each order after deployment', 'ariaLabel' => 'about 60 percent'],
            ['value' => '12h+', 'title' => 'Weekly Time Saved', 'description' => 'Manual hours recovered per week through automation', 'ariaLabel' => '12 plus hours'],
            ['value' => '5+', 'title' => 'Workflows Automated', 'description' => 'Business processes now running without manual steps', 'ariaLabel' => '5 plus'],
            ['value' => '100%', 'title' => 'Still in Use', 'description' => "Every system I've shipped is still running in production", 'ariaLabel' => 'still in use'],
        ],
        'quote' => [
            'text' => 'I measure success by what changes <em>after the software is shipped</em>. Not lines of code. Not technology choices. Business outcomes.',
            'cite' => '— Tahmeed Mahbub, Software Engineer',
        ],
    ],

    /* ---------------------------------------------------------------------
     * toolkit
     * ------------------------------------------------------------------ */
    'toolkit' => [
        'label' => 'Toolkit',
        'title' => 'Tools & technologies',
        'description' => 'Organized by purpose, not by hype. I reach for what solves the problem well.',
        'groups' => [
            'backend'   => ['label' => 'Backend', 'items' => ['PHP', 'Laravel', 'MySQL', 'PostgreSQL', 'REST APIs']],
            'frontend'  => ['label' => 'Frontend', 'items' => ['Livewire', 'Alpine.js', 'Tailwind CSS', 'Filament']],
            'workflow'  => ['label' => 'Workflow', 'items' => ['Laravel Queues', 'Webhooks', 'Cron Jobs', 'Event Broadcasting']],
            'aiTooling' => ['label' => 'AI & Tooling', 'items' => ['OpenAI API', 'Prompt Engineering', 'Git', 'Linux', 'Docker']],
            'exploring' => ['label' => 'Exploring', 'items' => ['Next.js', 'TypeScript', 'Python', 'LangChain', 'Supabase']],
        ],
        'note' => '* "Exploring" marks technologies I\'m actively learning.',
    ],

    /* ---------------------------------------------------------------------
     * contact
     * ------------------------------------------------------------------ */
    'contact' => [
        'label' => 'Contact',
        'title' => "Let's build something useful",
        'description' => "If you have a business problem that needs a technical solution — automation, internal tools, or a product you want to ship — I'd like to hear about it.",
        'help' => [
            'question' => 'What can I help with?',
            'chips' => ['Business Automation', 'Internal Tools', 'Laravel Systems', 'MVP Development', 'Workflow Optimization'],
        ],
        'channels' => [
            'email'    => ['label' => 'Email', 'value' => 'tahmeedmahbub@gmail.com', 'href' => 'mailto:tahmeedmahbub@gmail.com', 'desc' => 'Best for project inquiries', 'external' => false],
            'github'   => ['label' => 'GitHub', 'value' => 'github.com/TahmeedMahbub', 'href' => 'https://github.com/TahmeedMahbub', 'desc' => "See what I'm building", 'external' => true],
            'linkedin' => ['label' => 'LinkedIn', 'value' => 'linkedin.com/in/tahmeedmahbub', 'href' => 'https://linkedin.com/in/tahmeedmahbub', 'desc' => 'Professional background', 'external' => true],
        ],
        'note' => 'Currently open to freelance projects and full-time roles. Response time: usually within 24 hours.',
    ],
];
