import { Input } from '@/components/ui/input';
import { Search } from 'lucide-react';
import { useEffect, useState } from 'react';

interface SearchProps {
    value: string;
    onChange: (value: string) => void;
    placeholder?: string;
    className?: string;
}

export default function DebouncedSearch({ value, onChange, placeholder = 'Cari...', className = '' }: SearchProps) {
    const [search, setSearch] = useState(value);

    useEffect(() => {
        setSearch(value);
    }, [value]);

    useEffect(() => {
        const timer = setTimeout(() => {
            if (search !== value) {
                onChange(search);
            }
        }, 400);

        return () => clearTimeout(timer);
    }, [search, onChange, value]);

    return (
        <div className={`relative ${className}`}>
            <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
            <Input
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                placeholder={placeholder}
                className="pl-9 bg-white dark:bg-slate-900/60 dark:border-white/[0.08] dark:text-white"
            />
        </div>
    );
}
