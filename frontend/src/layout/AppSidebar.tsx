"use client";
import React, { useEffect, useRef, useState,useCallback } from "react";
import Link from "next/link";
import Image from "next/image";
import { usePathname } from "next/navigation";
import { useSidebar } from "../context/SidebarContext";
import { useAuth } from "../context/AuthContext";
import {
  ChatIcon,
  ChevronDownIcon,
  DocsIcon,
  GridIcon,
  HorizontaLDots,
  UserCircleIcon,
} from "../icons/index";
import { Calculator, Drama, Gauge, Settings, Users } from "lucide-react";

type SubNavItem = {
  name: string;
  path: string;
  pro?: boolean;
  new?: boolean;
  // Only rendered for this role; omitted entirely means visible to everyone.
  leaderOnly?: boolean;
};

type NavItem = {
  name: string;
  icon: React.ReactNode;
  path?: string;
  subItems?: SubNavItem[];
  // Only rendered for this role; omitted entirely means visible to everyone.
  leaderOnly?: boolean;
  // docs/adr.md ADR-046 #6 — only rendered when the user's organization has
  // this key in enabled_modules; omitted entirely means visible to everyone.
  requiresModule?: string;
};

const navItems: NavItem[] = [
  {
    icon: <GridIcon />,
    name: "Dashboard",
    subItems: [{ name: "Overview", path: "/", pro: false }],
  },
  {
    icon: <ChatIcon />,
    name: "Knowledge Assistant",
    path: "/chat",
  },
  {
    icon: <DocsIcon />,
    name: "Knowledge Management",
    leaderOnly: true,
    subItems: [
      { name: "Unanswered Questions", path: "/leader/unanswered-questions" },
      { name: "Knowledge Library", path: "/leader/knowledge-items" },
      { name: "Teach the Assistant", path: "/leader/knowledge-builder" },
      { name: "Document Ingestion", path: "/leader/source-documents" },
      { name: "Products", path: "/leader/products" },
      { name: "Knowledge Categories", path: "/leader/knowledge-categories" },
      { name: "Reported Answers", path: "/leader/answer-feedback" },
      { name: "Audit Log", path: "/leader/audit-log" },
    ],
  },
  {
    icon: <Drama size={20} />,
    name: "Sales Role-play",
    subItems: [
      { name: "Scenarios", path: "/roleplay-scenarios" },
      { name: "History", path: "/roleplay/history" },
      {
        name: "Training Types",
        path: "/leader/roleplay-training-types",
        leaderOnly: true,
      },
    ],
  },
  {
    icon: <Calculator size={20} />,
    name: "Calculators",
    path: "/tools",
    requiresModule: "jw_calculators",
  },
  {
    icon: <Users size={20} />,
    name: "Team",
    path: "/leader/agents",
    leaderOnly: true,
  },
  {
    icon: <Gauge size={20} />,
    name: "Usage",
    path: "/leader/usage",
    leaderOnly: true,
  },
  {
    icon: <Settings size={20} />,
    name: "Settings",
    path: "/leader/settings",
    leaderOnly: true,
  },
  {
    icon: <UserCircleIcon />,
    name: "User Profile",
    path: "/profile",
  },
];

const AppSidebar: React.FC = () => {
  const { isExpanded, isMobileOpen, isHovered, setIsHovered } = useSidebar();
  const { user } = useAuth();
  const pathname = usePathname();
  const isLeader = user?.role === "leader";
  const enabledModules = user?.organization?.enabled_modules ?? [];

  const renderMenuItems = (navItems: NavItem[]) => (
    <ul className="flex flex-col gap-4">
      {navItems.map((nav) => (
        <li key={nav.name}>
          {nav.subItems ? (
            <button
              onClick={() => handleSubmenuToggle(nav.name)}
              className={`menu-item group  ${
                openSubmenu === nav.name
                  ? "menu-item-active"
                  : "menu-item-inactive"
              } cursor-pointer ${
                !isExpanded && !isHovered
                  ? "lg:justify-center"
                  : "lg:justify-start"
              }`}
            >
              <span
                className={` ${
                  openSubmenu === nav.name
                    ? "menu-item-icon-active"
                    : "menu-item-icon-inactive"
                }`}
              >
                {nav.icon}
              </span>
              {(isExpanded || isHovered || isMobileOpen) && (
                <span className={`menu-item-text`}>{nav.name}</span>
              )}
              {(isExpanded || isHovered || isMobileOpen) && (
                <ChevronDownIcon
                  className={`ml-auto w-5 h-5 transition-transform duration-200  ${
                    openSubmenu === nav.name ? "rotate-180 text-brand-800 dark:text-brand-500" : ""
                  }`}
                />
              )}
            </button>
          ) : (
            nav.path && (
              <Link
                href={nav.path}
                className={`menu-item group ${
                  isActive(nav.path) ? "menu-item-active" : "menu-item-inactive"
                }`}
              >
                <span
                  className={`${
                    isActive(nav.path)
                      ? "menu-item-icon-active"
                      : "menu-item-icon-inactive"
                  }`}
                >
                  {nav.icon}
                </span>
                {(isExpanded || isHovered || isMobileOpen) && (
                  <span className={`menu-item-text`}>{nav.name}</span>
                )}
              </Link>
            )
          )}
          {nav.subItems && (isExpanded || isHovered || isMobileOpen) && (
            <div
              ref={(el) => {
                subMenuRefs.current[nav.name] = el;
              }}
              className="overflow-hidden transition-all duration-300"
              style={{
                height:
                  openSubmenu === nav.name
                    ? `${subMenuHeight[nav.name] ?? 0}px`
                    : "0px",
              }}
            >
              <ul className="mt-2 space-y-1 ml-9">
                {nav.subItems
                  .filter((subItem) => !subItem.leaderOnly || isLeader)
                  .map((subItem) => (
                  <li key={subItem.name}>
                    <Link
                      href={subItem.path}
                      className={`menu-dropdown-item ${
                        isActive(subItem.path)
                          ? "menu-dropdown-item-active"
                          : "menu-dropdown-item-inactive"
                      }`}
                    >
                      {subItem.name}
                      <span className="flex items-center gap-1 ml-auto">
                        {subItem.new && (
                          <span
                            className={`ml-auto ${
                              isActive(subItem.path)
                                ? "menu-dropdown-badge-active"
                                : "menu-dropdown-badge-inactive"
                            } menu-dropdown-badge `}
                          >
                            new
                          </span>
                        )}
                        {subItem.pro && (
                          <span
                            className={`ml-auto ${
                              isActive(subItem.path)
                                ? "menu-dropdown-badge-active"
                                : "menu-dropdown-badge-inactive"
                            } menu-dropdown-badge `}
                          >
                            pro
                          </span>
                        )}
                      </span>
                    </Link>
                  </li>
                ))}
              </ul>
            </div>
          )}
        </li>
      ))}
    </ul>
  );

  const [openSubmenu, setOpenSubmenu] = useState<string | null>(null);
  const [subMenuHeight, setSubMenuHeight] = useState<Record<string, number>>(
    {}
  );
  const subMenuRefs = useRef<Record<string, HTMLDivElement | null>>({});

  const isActive = useCallback((path: string) => path === pathname, [pathname]);

  useEffect(() => {
    // Check if the current path matches any submenu item
    let submenuMatched = false;
    navItems.forEach((nav) => {
      if (nav.subItems) {
        nav.subItems.forEach((subItem) => {
          if (isActive(subItem.path)) {
            setOpenSubmenu(nav.name);
            submenuMatched = true;
          }
        });
      }
    });

    // If no submenu item matches, close the open submenu
    if (!submenuMatched) {
      setOpenSubmenu(null);
    }
  }, [pathname, isActive]);

  useEffect(() => {
    // Set the height of the submenu items when the submenu is opened
    if (openSubmenu !== null) {
      if (subMenuRefs.current[openSubmenu]) {
        setSubMenuHeight((prevHeights) => ({
          ...prevHeights,
          [openSubmenu]: subMenuRefs.current[openSubmenu]?.scrollHeight || 0,
        }));
      }
    }
  }, [openSubmenu]);

  const handleSubmenuToggle = (name: string) => {
    setOpenSubmenu((prevOpenSubmenu) =>
      prevOpenSubmenu === name ? null : name
    );
  };

  return (
    <aside
      className={`fixed mt-16 flex flex-col lg:mt-0 top-0 px-5 left-0 bg-white dark:bg-obsidian-surface dark:border-obsidian-outline-variant text-gray-900 h-screen transition-all duration-300 ease-in-out z-50 border-r border-gray-200
        ${
          isExpanded || isMobileOpen
            ? "w-[var(--sidebar-width-expanded)]"
            : isHovered
            ? "w-[var(--sidebar-width-expanded)]"
            : "w-[var(--sidebar-width-collapsed)]"
        }
        ${isMobileOpen ? "translate-x-0" : "-translate-x-full"}
        lg:translate-x-0`}
      onMouseEnter={() => !isExpanded && setIsHovered(true)}
      onMouseLeave={() => setIsHovered(false)}
    >
      <div
        className={`py-8 flex  ${
          !isExpanded && !isHovered ? "lg:justify-center" : "justify-start"
        }`}
      >
        <Link href="/">
          {isExpanded || isHovered || isMobileOpen ? (
            <>
              <Image
                className="dark:hidden"
                src="/images/logo/logo.png"
                alt="Nakhoda"
                width={150}
                height={50}
              />
              <Image
                className="hidden dark:block"
                src="/images/logo/logo-dark.png"
                alt="Nakhoda"
                width={150}
                height={50}
              />
            </>
          ) : (
            <>
              <Image
                className="dark:hidden"
                src="/images/logo/logo-icon.png"
                alt="Nakhoda"
                width={32}
                height={39}
              />
              <Image
                className="hidden dark:block"
                src="/images/logo/logo-icon-dark.png"
                alt="Nakhoda"
                width={32}
                height={39}
              />
            </>
          )}
        </Link>
      </div>
      <div className="flex flex-col overflow-y-auto duration-300 ease-linear no-scrollbar">
        <nav className="mb-6">
          <div className="flex flex-col gap-4">
            <div>
              <h2
                className={`mb-4 text-xs uppercase flex leading-[20px] text-gray-400 ${
                  !isExpanded && !isHovered
                    ? "lg:justify-center"
                    : "justify-start"
                }`}
              >
                {isExpanded || isHovered || isMobileOpen ? (
                  "Menu"
                ) : (
                  <HorizontaLDots />
                )}
              </h2>
              {renderMenuItems(
                navItems.filter(
                  (nav) =>
                    (!nav.leaderOnly || isLeader) &&
                    (!nav.requiresModule || enabledModules.includes(nav.requiresModule))
                )
              )}
            </div>
          </div>
        </nav>
      </div>
    </aside>
  );
};

export default AppSidebar;
