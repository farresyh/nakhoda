import { Outfit } from 'next/font/google';
import { PrimeReactProvider } from 'primereact/api';
import './globals.css';
import "flatpickr/dist/flatpickr.css";
import { SidebarProvider } from '@/context/SidebarContext';
import { ThemeProvider } from '@/context/ThemeContext';
import { AuthProvider } from '@/context/AuthContext';
import { ToastProvider } from '@/components/ui/toast/Toast';

const outfit = Outfit({
  subsets: ["latin"],
});

export default function RootLayout({
  children,
}: Readonly<{
  children: React.ReactNode;
}>) {
  return (
    <html lang="en">
      <body className={`${outfit.className} dark:bg-obsidian-surface`}>
        {/*
          ADR-076: unstyled + ripple off — PrimeReact primitives carry no visual language of
          their own, Obsidian Gold (ADR-047) stays the only source via each primitive's own
          Tailwind `pt` classes. zIndex.toast raised above this app's own top tier (`z-999999`,
          src/app/globals.css's --z-index-999999, e.g. src/layout/MoreSheet.tsx) — PrimeReact's
          autoZIndex sets an inline z-index (not a class), so a Tailwind class on the toast's own
          `pt.root` can never win against it; this must be set here, at the provider, instead.
        */}
        <PrimeReactProvider
          value={{
            unstyled: true,
            ripple: false,
            zIndex: { modal: 1100, overlay: 1000, menu: 1000, tooltip: 1100, toast: 1000000 },
          }}
        >
          <AuthProvider>
            <ThemeProvider>
              <SidebarProvider>
                <ToastProvider>{children}</ToastProvider>
              </SidebarProvider>
            </ThemeProvider>
          </AuthProvider>
        </PrimeReactProvider>
      </body>
    </html>
  );
}
