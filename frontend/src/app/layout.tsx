import localFont from 'next/font/local';
import { PrimeReactProvider } from 'primereact/api';
import './globals.css';
import { SidebarProvider } from '@/context/SidebarContext';
import { ThemeProvider } from '@/context/ThemeContext';
import { AuthProvider } from '@/context/AuthContext';
import { ToastProvider } from '@/components/ui/toast/Toast';

// Vendored from Google Fonts (SIL OFL 1.1, licence in ./fonts/OFL.txt) instead of
// `next/font/google`. That helper downloads the font during the build, so a network
// blip fails the whole deployment while the previous release keeps serving — the
// exact way one Forge release died on 2026-10-26. Same family, same variable weight
// range, same latin + latin-ext subsets that `Outfit({ subsets: ["latin"] })` resolved to.
const outfit = localFont({
  src: [
    { path: './fonts/outfit-latin.woff2', weight: '100 900', style: 'normal' },
    { path: './fonts/outfit-latin-ext.woff2', weight: '100 900', style: 'normal' },
  ],
  display: 'swap',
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
          Tailwind `pt` classes. Every zIndex key raised above this app's own top tier
          (`z-999999`, src/app/globals.css's --z-index-999999, e.g. src/layout/MoreSheet.tsx) —
          PrimeReact's autoZIndex sets z-index via direct inline-style DOM manipulation (not a
          class), so a Tailwind class on a primitive's own `pt` can never win against it; found
          live when Toast rendered hidden behind the app's sticky header (z-99999 vs Toast's
          default ~1200). Values keep PrimeReact's own default relative ordering (toast highest,
          then modal/tooltip, then overlay/menu lowest — Dropdown/MultiSelect/Calendar panels all
          use `overlay`), just shifted above the app's ceiling instead of starting at ~1000.
        */}
        <PrimeReactProvider
          value={{
            unstyled: true,
            ripple: false,
            zIndex: {
              overlay: 1000000,
              menu: 1000000,
              modal: 1000100,
              tooltip: 1000100,
              toast: 1000200,
            },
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
