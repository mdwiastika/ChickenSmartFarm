import { Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';

interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

interface Props {
    links: PaginationLink[];
    meta?: {
        from: number;
        to: number;
        total: number;
    };
}

export default function Pagination({ links, meta }: Props) {
    // Only render if we have pagination links
    if (!links || links.length <= 3) {
return null;
}

    const decodeHTML = (html: string) => {
        const txt = document.createElement('textarea');
        txt.innerHTML = html;

        return txt.value;
    };

    return (
        <div className="flex items-center justify-between border-t border-slate-100 dark:border-white/[0.06] bg-card/50 px-4 py-4 sm:px-6 rounded-b-xl">
            <div className="flex flex-1 flex-wrap justify-between gap-2 lg:hidden">
                {links[0]?.url ? (
                    <Link
                        href={links[0].url}
                        className="relative inline-flex items-center rounded-lg border border-slate-200 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-white/[0.08] dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800"
                    >
                        Sebelumnya
                    </Link>
                ) : (
                    <span className="relative inline-flex items-center rounded-lg border border-slate-200 bg-slate-50 px-4 py-2 text-sm font-medium text-slate-400 dark:border-white/[0.08] dark:bg-slate-900/40 dark:text-slate-600">
                        Sebelumnya
                    </span>
                )}
                {links[links.length - 1]?.url ? (
                    <Link
                        href={links[links.length - 1].url!}
                        className="relative inline-flex items-center rounded-lg border border-slate-200 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-white/[0.08] dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800"
                    >
                        Selanjutnya
                    </Link>
                ) : (
                    <span className="relative inline-flex items-center rounded-lg border border-slate-200 bg-slate-50 px-4 py-2 text-sm font-medium text-slate-400 dark:border-white/[0.08] dark:bg-slate-900/40 dark:text-slate-600">
                        Selanjutnya
                    </span>
                )}
            </div>

            <div className="hidden lg:flex lg:flex-1 lg:flex-wrap lg:items-center lg:justify-between lg:gap-2">
                <div>
                    {meta && (
                        <p className="text-sm text-slate-500 dark:text-slate-400">
                            Menampilkan <span className="font-semibold text-slate-700 dark:text-slate-200">{meta.from}</span> sampai{' '}
                            <span className="font-semibold text-slate-700 dark:text-slate-200">{meta.to}</span> dari{' '}
                            <span className="font-semibold text-slate-700 dark:text-slate-200">{meta.total}</span> data
                        </p>
                    )}
                </div>
                <div>
                    <nav className="isolate flex flex-wrap -space-x-px rounded-lg" aria-label="Pagination">
                        {links.map((link, i) => {
                            const isPrev = i === 0;
                            const isNext = i === links.length - 1;
                            const label = decodeHTML(link.label);

                            if (!link.url) {
                                return (
                                    <span
                                        key={i}
                                        className={`relative inline-flex items-center px-3 py-2 text-sm font-semibold text-slate-400 dark:text-slate-600 focus:outline-none ${
                                            isPrev
                                                ? 'rounded-l-lg'
                                                : isNext
                                                ? 'rounded-r-lg'
                                                : ''
                                        }`}
                                    >
                                        {isPrev ? <ChevronLeft className="h-4 w-4" /> : isNext ? <ChevronRight className="h-4 w-4" /> : label}
                                    </span>
                                );
                            }

                            return (
                                <Link
                                    key={i}
                                    href={link.url}
                                    className={`relative inline-flex items-center px-3 py-2 text-sm font-semibold transition-all duration-200 focus:z-20 focus:outline-none ${
                                        link.active
                                            ? 'z-10 rounded-lg bg-sky-600 text-white dark:bg-sky-500'
                                            : 'text-slate-600 hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800 rounded-lg border-none'
                                    } ${
                                        isPrev
                                            ? 'rounded-l-lg'
                                            : isNext
                                            ? 'rounded-r-lg'
                                            : ''
                                    }`}
                                >
                                    {isPrev ? <ChevronLeft className="h-4 w-4" /> : isNext ? <ChevronRight className="h-4 w-4" /> : label}
                                </Link>
                            );
                        })}
                    </nav>
                </div>
            </div>
        </div>
    );
}
