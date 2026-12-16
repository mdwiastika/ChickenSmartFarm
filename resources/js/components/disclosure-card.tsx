import { ChevronDown } from 'lucide-react';
import type { ReactNode } from 'react';

export function DisclosureCard({ summary, children }: { summary: ReactNode; children: ReactNode }) {
    return (
        <details className="group rounded-xl border border-slate-200 bg-slate-50/60 dark:border-white/10 dark:bg-slate-800/30">
            <summary className="flex cursor-pointer list-none items-center gap-3 rounded-xl p-3 focus-visible:outline-2 focus-visible:outline-sky-500 [&::-webkit-details-marker]:hidden">
                <div className="min-w-0 flex-1">{summary}</div>
                <ChevronDown aria-hidden="true" className="size-4 shrink-0 text-muted-foreground transition-transform group-open:rotate-180" />
            </summary>
            <div className="min-w-0 space-y-3 border-t border-slate-200 p-3 dark:border-white/10">{children}</div>
        </details>
    );
}
