import assert from "node:assert/strict";
import { test } from "node:test";
import loader from "./recording-loader.cjs";

const { load } = loader;
const nav = load("src/layout/navItems.tsx", {
  "../icons/index": { ChatIcon: "svg", DocsIcon: "svg", GridIcon: "svg", UserCircleIcon: "svg" },
});
const { default: MoreSheet } = load("src/layout/MoreSheet.tsx", {
  "next/link": { default: "a" },
  "@/components/ui/modal": { Modal: "shared-modal" },
  "./navItems": nav,
});
function tabBar(pathname, role = "agent", enabledModules = []) {
  let open = false;
  const { default: BottomTabBar } = load("src/layout/BottomTabBar.tsx", {
    react: {
      useEffect() {},
      useId: () => "more-sheet",
      useState: () => [open, (value) => { open = value; }],
    },
    "next/link": { default: "a" },
    "next/navigation": { usePathname: () => pathname },
    "@/context/AuthContext": { useAuth: () => ({ user: { role, organization: { enabled_modules: enabledModules } } }) },
    "./MoreSheet": { default: "more-sheet" },
    "./navItems": nav,
  });
  return BottomTabBar;
}
const visible = (item) => item.props.children[1].props.children;
const tabs = (render) => render().props.children[0].props.children.flat();

for (const role of ["agent", "leader"]) {
  test(`${role}: five equal mobile slots retain their destinations and complete accessible names`, () => {
    const render = tabBar("/", role);
    const [bar] = render().props.children;
    assert.match(bar.props.className, /\bgrid-cols-5\b/);
    assert.match(bar.props.className, /\bsm:hidden\b/);
    assert.deepEqual(
      tabs(render).map((item) => [item.props.href ?? null, visible(item), item.props["aria-label"] ?? visible(item)]),
      [
        ["/", "Dashboard", "Dashboard"],
        ["/chat", "Knowledge", "Knowledge Assistant"],
        [null, "More", "More"],
        role === "agent" ? ["/roleplay-scenarios", "Role-play", "Sales Role-play"] : ["/leader/agents", "Team", "Team"],
        ["/profile", "Profile", "User Profile"],
      ],
    );
  });
}

test("More exposes an expanded dialog control and retains its actual trigger as the focus return target", () => {
  const render = tabBar("/");
  let trigger = tabs(render)[2];
  assert.equal(trigger.props["aria-haspopup"], "dialog");
  assert.equal(trigger.props["aria-expanded"], false);

  const events = [];
  trigger.props.onClick({ currentTarget: { focus: (options) => events.push(options) } });
  trigger = tabs(render)[2];
  const sheet = render().props.children[1];
  assert.deepEqual(events, [{ preventScroll: true }]);
  assert.equal(trigger.props["aria-expanded"], true);
  assert.equal(trigger.props["aria-controls"], sheet.props.id);
  assert.equal(sheet.props.isOpen, true);
  sheet.props.onClose();
  assert.equal(tabs(render)[2].props["aria-expanded"], false);
});

test("mobile destinations announce page vs section, without false prefix matches", () => {
  const active = (path) => tabs(tabBar(path))
    .filter((item) => item.props["aria-current"])
    .map((item) => [item.props.href, item.props["aria-current"]]);

  assert.deepEqual(active("/"), [["/", "page"]]);
  assert.deepEqual(active("/profile/"), [["/profile", "page"]]);
  assert.deepEqual(active("/chat/history"), [["/chat", "location"]]);
  assert.deepEqual(active("/chat/questions/123"), [["/chat", "location"]]);
  assert.deepEqual(active("/roleplay-scenarios"), [["/roleplay-scenarios", "page"]]);
  assert.deepEqual(active("/roleplay/history"), [["/roleplay-scenarios", "location"]]);
  assert.deepEqual(active("/roleplay/recording-analysis/123"), [["/roleplay-scenarios", "location"]]);
  assert.deepEqual(active("/roleplay/123"), [["/roleplay-scenarios", "location"]]);
  assert.deepEqual(active("/roleplayers"), []);
  assert.deepEqual(active("/chatbot"), []);
});

test("More uses a named shared bottom dialog and links scoped to role and enabled modules", () => {
  let closed = 0;
  const [, agentSheet] = tabBar("/faraid/cases/13", "agent", ["faraid_calculator"])().props.children;
  const modal = MoreSheet({ ...agentSheet.props, isOpen: true, onClose: () => closed++ });
  const [heading, list] = modal.props.children;
  const links = list.props.children.map((row) => row.props.children);
  assert.equal(modal.type, "shared-modal");
  assert.equal(modal.props.position, "bottom");
  assert.equal(modal.props.labelledBy, heading.props.children[0].props.id);
  assert.equal(heading.props.children[1].props["data-pc-autofocus"], "true");
  assert.deepEqual(links.map((link) => link.props.href), ["/faraid/new", "/client-tracker", "/support"]);
  assert.equal(links[0].props["aria-current"], "location");
  assert.equal(links.every((link) => link.props.tabIndex === 0), true);
  assert.equal(links[1].props["aria-current"], undefined);
  links[0].props.onNavigate();
  assert.equal(closed, 1);

  const [, leaderSheet] = tabBar("/roleplay/history", "leader")().props.children;
  const leaderLinks = MoreSheet(leaderSheet.props).props.children[1].props.children.map((row) => row.props.children);
  const current = leaderLinks.filter((link) => link.props["aria-current"]);
  assert.equal(current.length, 1);
  assert.equal(current[0].props.href, "/roleplay-scenarios");
  assert.equal(current[0].props["aria-current"], "location");
  assert.equal(leaderLinks.some((link) => link.props.href === "/tools"), false);
});

test("bottom sheets keep Dialog accessibility and scrolling without changing centered modals", () => {
  const { Modal } = load("src/components/ui/modal/index.tsx", { "primereact/dialog": { Dialog: "prime-dialog" } });
  const onClose = () => {};
  const bottom = Modal({ id: "more-sheet", position: "bottom", isOpen: true, onClose, labelledBy: "more-heading", showCloseButton: false });
  assert.equal(bottom.type, "prime-dialog");
  assert.equal(bottom.props.id, "more-sheet");
  assert.equal(bottom.props.position, "bottom");
  assert.equal(bottom.props.onHide, onClose);
  assert.equal(bottom.props.modal, true);
  assert.equal(bottom.props.closeOnEscape, true);
  assert.equal(bottom.props.blockScroll, true);
  assert.equal(bottom.props.dismissableMask, true);
  assert.equal(bottom.props.pt.root["aria-labelledby"], "more-heading");
  assert.match(bottom.props.pt.content.className, /overflow-y-auto/);
  assert.match(bottom.props.pt.content.className, /--safe-bottom/);
  const center = Modal({ isOpen: true, onClose, size: "md" });
  assert.equal(center.props.position, "center");
  assert.match(center.props.className, /max-w-\[560px\]/);
  assert.equal(center.props.pt.content.className, "");
});


test('one individually authorized leader gets a single ACP entry on both menus, never other calculators', () => {
  const singleEntry = nav.visibleNavItems("leader", [], true).find(item => item.name === "Jadual Anggaran ACP");
  assert.equal(singleEntry.path, "/tools?calc=majestic_acp");
  assert.equal(nav.getMobileNavCurrent(singleEntry, "/tools", true), "page");
  const path = (items) => items.filter(item => item.path?.split('?')[0] === '/tools').map(item => item.name);
  for (const [role, mods, acp, expected] of [
    ['leader', [], true, ['Jadual Anggaran ACP']], ['leader', [], false, []],
    ['agent', [], true, []], ['agent', ['jw_calculators'], false, ['Calculators']],
    ['leader', ['jw_calculators'], true, ['Calculators']],
  ]) {
    assert.deepEqual(path(nav.visibleNavItems(role, mods, acp)), expected);
    assert.deepEqual(path(nav.getMobileNavSplit(role, mods, acp).overflow), expected);
  }
});
