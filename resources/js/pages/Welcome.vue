<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import GithubIcon from '@/components/icons/GithubIcon.vue';
import { dashboard, login, register } from '@/routes';

const page = usePage<{ auth: { user: { id: number } | null } }>();

const user = computed(() => page.props.auth?.user ?? null);
</script>

<template>
    <Head title="Image generation, priced before you commit" />

    <div class="min-h-screen bg-background text-foreground">
        <div
            class="mx-auto flex min-h-screen w-full max-w-6xl flex-col px-5 md:px-8"
        >
            <header
                class="flex items-center justify-between gap-3 border-b border-border py-4 md:py-5"
            >
                <Link
                    href="/"
                    class="flex items-center gap-2.5 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none"
                >
                    <AppLogoIcon class="size-7 shrink-0" />
                    <span
                        class="font-mono text-[11px] tracking-[0.2em] whitespace-nowrap uppercase"
                    >
                        Pixelforge<span class="hidden sm:inline"> Studio</span>
                    </span>
                </Link>

                <nav
                    class="flex items-center gap-1.5 sm:gap-2"
                    aria-label="Account"
                >
                    <a
                        href="https://pixelforge.promptedit.dev/docs"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="hidden rounded-sm px-2.5 py-2 text-xs text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:inline-flex"
                    >
                        API docs
                    </a>

                    <template v-if="user">
                        <Link
                            :href="register()"
                            class="rounded-sm px-2.5 py-2 text-xs whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        >
                            New generation
                        </Link>
                        <Link
                            :href="dashboard()"
                            class="rounded-sm bg-primary px-3.5 py-2 text-xs font-medium whitespace-nowrap text-primary-foreground transition-opacity hover:opacity-90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none"
                        >
                            Open studio
                        </Link>
                    </template>

                    <template v-else>
                        <Link
                            :href="login()"
                            class="rounded-sm px-2.5 py-2 text-xs whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        >
                            Log in
                        </Link>
                        <Link
                            :href="register()"
                            class="rounded-sm bg-primary px-3.5 py-2 text-xs font-medium whitespace-nowrap text-primary-foreground transition-opacity hover:opacity-90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none"
                        >
                            Create account
                        </Link>
                    </template>
                </nav>
            </header>

            <main class="flex-1">
                <section
                    class="grid gap-10 pb-10 md:pb-14 lg:grid-cols-[1.02fr_0.98fr] lg:items-center lg:gap-14"
                >
                    <div class="max-w-[38rem] pt-8 md:pt-12 lg:pt-0">
                        <h1
                            class="text-[clamp(2.35rem,5vw,3.75rem)] leading-[1.03] font-semibold tracking-[-0.03em] text-balance"
                        >
                            Know the price before the image exists.
                        </h1>

                        <p
                            class="mt-5 max-w-[52ch] text-[15px] leading-relaxed text-muted-foreground md:text-base"
                        >
                            Write a prompt, choose a size and quality, and see
                            the whole cost — Pixelforge's token rates plus a 25%
                            markup — before you commit. When the image lands,
                            the exact charge is recorded. If it fails, you pay
                            nothing.
                        </p>

                        <div class="mt-7 flex flex-wrap items-center gap-3">
                            <template v-if="user">
                                <Link
                                    :href="dashboard()"
                                    class="rounded-sm bg-primary px-5 py-2.5 text-sm font-medium text-primary-foreground transition-opacity hover:opacity-90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none"
                                >
                                    Open your studio
                                </Link>
                                <Link
                                    :href="register()"
                                    class="rounded-sm border border-border px-5 py-2.5 text-sm transition-colors hover:border-primary/60 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                >
                                    Generate an image
                                </Link>
                            </template>

                            <template v-else>
                                <Link
                                    :href="register()"
                                    class="rounded-sm bg-primary px-5 py-2.5 text-sm font-medium text-primary-foreground transition-opacity hover:opacity-90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none"
                                >
                                    Create an account
                                </Link>
                                <Link
                                    :href="login()"
                                    class="rounded-sm border border-border px-5 py-2.5 text-sm transition-colors hover:border-primary/60 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                >
                                    Log in
                                </Link>
                            </template>
                        </div>

                        <p
                            class="mt-6 flex flex-wrap items-center gap-x-3 gap-y-1 border-t border-border pt-3.5 font-mono text-[11px] tracking-wide text-muted-foreground tabular-nums"
                        >
                            <span>Estimated up front.</span>
                            <span
                                class="h-[3px] w-[3px] rounded-full bg-muted-foreground/60"
                                aria-hidden="true"
                            />
                            <span>Charged once.</span>
                            <span
                                class="h-[3px] w-[3px] rounded-full bg-muted-foreground/60"
                                aria-hidden="true"
                            />
                            <span>Failed is free.</span>
                        </p>
                    </div>

                    <figure
                        class="print-art relative mx-auto w-full max-w-[23rem] lg:max-w-[24rem]"
                    >
                        <div
                            class="relative aspect-square overflow-hidden rounded-sm border border-border bg-[oklch(0.16_0.015_70)]"
                        >
                            <img
                                src="/images/contact-print.webp"
                                alt="An amber beam sweeping through fog over dark water, standing in for a generated print."
                                class="h-full w-full object-cover"
                                width="1024"
                                height="1024"
                                fetchpriority="high"
                            />
                            <div
                                class="absolute inset-x-0 top-0 bg-gradient-to-b from-black/80 via-black/40 to-transparent px-4 pt-4 pb-16"
                            >
                                <p
                                    class="font-mono text-[10px] tracking-[0.18em] text-white/70 uppercase"
                                >
                                    Prompt
                                </p>
                                <p
                                    class="mt-1 max-w-[30ch] text-sm leading-snug text-white"
                                >
                                    A lighthouse in a storm, long exposure,
                                    contact print
                                </p>
                            </div>
                        </div>

                        <div
                            class="mx-auto mt-3 w-full rounded-sm border border-border bg-card p-3.5 shadow-[0_18px_40px_-30px_rgba(0,0,0,0.45)]"
                        >
                            <div
                                class="flex items-baseline justify-between gap-3 border-b border-border pb-2.5"
                            >
                                <span
                                    class="font-mono text-[10px] tracking-[0.16em] text-muted-foreground uppercase"
                                >
                                    Generation
                                </span>
                                <span
                                    class="inline-flex items-center gap-1.5 font-mono text-[10px] tracking-[0.12em] text-emerald-600 uppercase dark:text-emerald-400"
                                >
                                    <span
                                        class="h-1.5 w-1.5 rounded-full bg-current"
                                    />
                                    Succeeded
                                </span>
                            </div>

                            <dl
                                class="mt-2.5 space-y-1.5 font-mono text-[11px] tabular-nums"
                            >
                                <div class="flex justify-between gap-4">
                                    <dt class="text-muted-foreground">
                                        Estimated
                                    </dt>
                                    <dd>$0.0738</dd>
                                </div>
                                <div class="flex justify-between gap-4">
                                    <dt class="text-muted-foreground">
                                        Reserved max
                                    </dt>
                                    <dd>$0.0881</dd>
                                </div>
                                <div class="flex justify-between gap-4">
                                    <dt class="text-muted-foreground">
                                        Charged
                                    </dt>
                                    <dd class="font-medium">$0.0738</dd>
                                </div>
                            </dl>

                            <div
                                class="mt-3 flex justify-between gap-4 border-t border-dashed border-border pt-2.5 font-mono text-[11px] tabular-nums"
                            >
                                <span class="text-muted-foreground">
                                    If it had failed
                                </span>
                                <span>$0.00</span>
                            </div>

                            <p
                                class="mt-3 font-mono text-[10px] text-muted-foreground"
                            >
                                1024×1024 · medium · 25% markup included
                            </p>
                        </div>

                        <figcaption class="sr-only">
                            A worked example: a one-thousand character prompt at
                            1024 by 1024, medium quality. The estimate is
                            $0.0738, the reserved maximum is $0.0881, and the
                            actual charge is $0.0738.
                        </figcaption>
                    </figure>
                </section>

                <section class="border-t border-border py-14 md:py-20">
                    <div
                        class="grid gap-8 lg:grid-cols-[0.75fr_1.25fr] lg:gap-16"
                    >
                        <h2
                            class="max-w-[16ch] text-2xl font-semibold tracking-tight text-balance md:text-3xl"
                        >
                            Three rules, enforced in code.
                        </h2>

                        <dl class="border-y border-border">
                            <div
                                class="grid gap-1 py-5 sm:grid-cols-[11rem_1fr] sm:gap-6"
                            >
                                <dt class="text-sm font-medium">
                                    Priced up front
                                </dt>
                                <dd
                                    class="max-w-[52ch] text-sm leading-relaxed text-muted-foreground"
                                >
                                    Every submission shows an estimate, a range,
                                    and the maximum we reserve. The cost is
                                    never something you discover afterwards.
                                </dd>
                            </div>

                            <div
                                class="grid gap-1 border-t border-border py-5 sm:grid-cols-[11rem_1fr] sm:gap-6"
                            >
                                <dt class="text-sm font-medium">
                                    Charged once
                                </dt>
                                <dd
                                    class="max-w-[52ch] text-sm leading-relaxed text-muted-foreground"
                                >
                                    Duplicate, late, or out-of-order webhooks
                                    cannot charge twice. One ledger row per
                                    generation, written under a row lock, with
                                    the provider's own token counts.
                                </dd>
                            </div>

                            <div
                                class="grid gap-1 border-t border-border py-5 sm:grid-cols-[11rem_1fr] sm:gap-6"
                            >
                                <dt class="text-sm font-medium">
                                    Failures are free
                                </dt>
                                <dd
                                    class="max-w-[52ch] text-sm leading-relaxed text-muted-foreground"
                                >
                                    Rejected prompts, rate limits, and
                                    generations that fail after acceptance
                                    release the hold. The card says what
                                    happened and that nothing was charged.
                                </dd>
                            </div>
                        </dl>
                    </div>

                    <p
                        class="mt-8 max-w-[70ch] font-mono text-[11px] leading-relaxed text-muted-foreground"
                    >
                        Also handled: Pixelforge's rate and concurrency limits,
                        duplicate and out-of-order deliveries, image links that
                        expire after 24 hours, and a daily reconciliation
                        against the provider's usage report.
                    </p>
                </section>
            </main>

            <footer
                class="mt-auto flex flex-col gap-3 border-t border-border py-5 sm:flex-row sm:items-center sm:justify-between"
            >
                <p
                    class="font-mono text-[10px] tracking-[0.16em] text-muted-foreground uppercase"
                >
                    Pixelforge Studio · USD pricing
                </p>

                <nav
                    class="flex items-center gap-4 text-xs text-muted-foreground"
                    aria-label="Elsewhere"
                >
                    <a
                        href="https://pixelforge.promptedit.dev/docs"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="underline-offset-4 transition-colors hover:text-foreground hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        API docs
                    </a>
                    <a
                        href="https://github.com/wilsenhc/pixelforge-assessment"
                        target="_blank"
                        rel="noopener noreferrer"
                        aria-label="Repository on GitHub"
                        class="transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        <GithubIcon />
                    </a>
                </nav>
            </footer>
        </div>
    </div>
</template>

<style scoped>
.print-art {
    background:
        radial-gradient(
            120% 80% at 72% 20%,
            color-mix(in oklab, var(--primary) 60%, transparent) 0%,
            transparent 58%
        ),
        linear-gradient(
            155deg,
            oklch(0.28 0.03 70) 0%,
            oklch(0.13 0.012 70) 62%
        );
}

@media (prefers-reduced-motion: no-preference) {
    .print-art {
        animation: print-in 700ms cubic-bezier(0.16, 1, 0.3, 1) both;
    }

    @keyframes print-in {
        from {
            opacity: 0;
            transform: translateY(14px) scale(0.988);
            filter: blur(6px);
        }
    }
}
</style>
