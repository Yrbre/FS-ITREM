import type { ReactNode } from "react";

export default function GuestLayout({ children }: { children: ReactNode }) {
    return (
        <main className="grid min-h-dvh place-items-center bg-canvas px-4 py-10">
            <div className="w-full max-w-[26rem] rounded-card border border-line bg-surface p-6 sm:p-8">
                <div className="mb-8 flex flex-col items-center text-center">
                    <img
                        src="/images/baracoal-logo.png"
                        alt="Baracoal — PT. Bara Alam Utama"
                        width={93}
                        height={80}
                        className="h-20 w-[93px]"
                    />
                    <p className="mt-4 text-h2 font-medium tracking-tight text-ink">
                        IT-REM
                    </p>
                    <p className="text-caption text-muted">
                        IT Renewal &amp; Reminder Management
                    </p>
                </div>
                {children}
            </div>
        </main>
    );
}
