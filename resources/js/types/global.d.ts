import type { Region } from '@/lib/dates';
import type { Linking } from '@/Shell/linkables/use-linking';
import type { Auth } from '@/types/auth';
import type { MiniApp } from '@/types/miniapp';

declare module 'react' {
    // eslint-disable-next-line @typescript-eslint/no-unused-vars -- an augmentation must repeat React's type parameter
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

/*
 * sharedPageProps — mirrors what app/Http/Middleware/HandleInertiaRequests::share()
 * actually returns. Update both sides together when the shape changes.
 */
declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            version: { label: string; url: string | null } | null;
            passwordSignIn: boolean;
            auth: Auth;
            miniApps: MiniApp[];
            linking: Linking | null;
            /* The household's date (GHAR_TIMEZONE), as YYYY-MM-DD. */
            today: string;
            region: Region;
            [key: string]: unknown;
        };
    }
}
