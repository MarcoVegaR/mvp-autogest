import { Link } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import AppLogoIcon from '@/components/app-logo-icon';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { home } from '@/routes';

export default function AuthCardLayout({
    children,
    title,
    description,
}: PropsWithChildren<{
    name?: string;
    title?: string;
    description?: string;
}>) {
    const currentYear = new Date().getFullYear();

    return (
        <div className="flex min-h-svh flex-col bg-muted px-4 py-2 sm:px-6 sm:py-8">
            <main className="grid flex-1 place-items-center">
                <div className="w-full max-w-[440px]">
                    <Card className="gap-0 rounded-xl border-border/80 p-0 shadow-sm">
                        <CardHeader className="gap-0 px-7 pt-7 pb-0 sm:px-8 sm:pt-8">
                            <Link
                                href={home()}
                                className="flex items-center gap-4 self-start rounded-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-4 focus-visible:outline-none"
                            >
                                <AppLogoIcon className="h-14 w-auto shrink-0 object-contain" />
                                <span
                                    aria-hidden="true"
                                    className="h-10 border-l border-border"
                                />
                                <span className="grid gap-1.5 text-left">
                                    <span className="text-xl leading-none font-bold tracking-tight text-foreground">
                                        Autogestión
                                    </span>
                                    <span className="text-[13px] leading-4 text-muted-foreground">
                                        Portal del trabajador
                                    </span>
                                </span>
                            </Link>
                            {(title || description) && (
                                <div className="flex flex-col gap-2 pt-7 text-left">
                                    {title && (
                                        <CardTitle className="text-[1.7rem] leading-8 font-semibold tracking-[-0.025em]">
                                            {title}
                                        </CardTitle>
                                    )}
                                    {description && (
                                        <CardDescription className="text-sm leading-5">
                                            {description}
                                        </CardDescription>
                                    )}
                                </div>
                            )}
                        </CardHeader>
                        <CardContent className="px-7 pt-8 pb-7 sm:px-8 sm:pt-9 sm:pb-8">
                            {children}
                        </CardContent>
                    </Card>
                </div>
            </main>
            <footer className="pt-6 text-center text-xs text-muted-foreground">
                © {currentYear} Alcaldía de Chacao
            </footer>
        </div>
    );
}
