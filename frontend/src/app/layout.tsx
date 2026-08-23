import { Outfit } from 'next/font/google';
import { PrimeReactProvider } from 'primereact/api';
import './globals.css';
import "flatpickr/dist/flatpickr.css";
import { SidebarProvider } from '@/context/SidebarContext';
import { ThemeProvider } from '@/context/ThemeContext';
import { AuthProvider } from '@/context/AuthContext';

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
        {/* ADR-076: unstyled + ripple off — PrimeReact primitives carry no visual language of their own, Obsidian Gold (ADR-047) stays the only source via each primitive's own Tailwind `pt` classes */}
        <PrimeReactProvider value={{ unstyled: true, ripple: false }}>
          <AuthProvider>
            <ThemeProvider>
              <SidebarProvider>{children}</SidebarProvider>
            </ThemeProvider>
          </AuthProvider>
        </PrimeReactProvider>
      </body>
    </html>
  );
}
