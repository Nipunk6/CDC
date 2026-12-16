"use client";

import { useEffect, useState } from "react";
import { Alert, Box, Chip, LinearProgress, Paper, Snackbar, Stack, Switch, Tab, Tabs, Typography } from "@mui/material";

import PageHeader from "@/components/shared/pageheader";
import { adminApi } from "@/lib/adminapi";
import { ROLE_LABELS } from "@/lib/constants";
import { MENU_ICONS } from "@/lib/menuicons";

// Upgrade 3.9: Settings > Menus (super admins only). Each portal's menu comes from the menu_items table; turning an
// item off hides it from that portal's menu and closes the page (and the API it alone uses) for everyone except
// super admins. Every change is in the Audit Log.

const ROLES = ["admin", "student", "company", "mentor"];

export default function AdminMenusPage() {
  const [roles, setRoles] = useState(null);
  const [role, setRole] = useState("admin");
  const [busy, setBusy] = useState(null);
  const [error, setError] = useState(null);
  const [notice, setNotice] = useState(null);

  useEffect(() => {
    adminApi("/admin/menus")
      .then((response) => setRoles(response.roles ?? {}))
      .catch((e) => setError(e instanceof Error ? e.message : "Could not load the menus."));
  }, []);

  const toggle = async (item, enabled) => {
    setBusy(item.id);
    setError(null);
    try {
      const response = await adminApi(`/admin/menus/${item.id}`, { method: "PATCH", body: JSON.stringify({ enabled }) });
      setRoles((current) => ({
        ...current,
        [item.role]: current[item.role].map((row) => (row.id === item.id ? { ...row, enabled: response.item.enabled } : row)),
      }));
      setNotice(response.message);
    } catch (e) {
      setError(e instanceof Error ? e.message : "Could not save the change.");
    } finally {
      setBusy(null);
    }
  };

  const items = roles?.[role] ?? [];
  const sections = items.reduce((groups, item) => {
    const last = groups[groups.length - 1];
    if (last?.heading === item.section) last.items.push(item);
    else groups.push({ heading: item.section, items: [item] });
    return groups;
  }, []);
  const offCount = (key) => (roles?.[key] ?? []).filter((item) => !item.enabled).length;

  return (
    <>
      <PageHeader
        title="Menus"
        subtitle="Choose which pages each portal shows. A page you turn off leaves the menu and stops opening for everyone except super admins; the rest of the portal keeps working."
        backHref="/admin/settings"
        backLabel="Back to Settings"
      />
      {error && (
        <Alert severity="error" sx={{ mb: 2 }} onClose={() => setError(null)}>
          {error}
        </Alert>
      )}

      <Paper sx={{ mb: 2 }}>
        <Tabs value={role} onChange={(_e, value) => setRole(value)} variant="scrollable" allowScrollButtonsMobile aria-label="Portal">
          {ROLES.map((key) => (
            <Tab key={key} value={key} label={offCount(key) ? `${ROLE_LABELS[key]} (${offCount(key)} off)` : ROLE_LABELS[key]} />
          ))}
        </Tabs>
      </Paper>

      {!roles && <LinearProgress />}
      <Stack spacing={2}>
        {sections.map((section) => (
          <Paper key={section.heading} sx={{ p: { xs: 2, sm: 2.5 } }}>
            <Typography variant="subtitle1" fontWeight={700} component="h2" sx={{ mb: 1 }}>
              {section.heading}
            </Typography>
            <Stack divider={<Box sx={{ borderTop: 1, borderColor: "divider" }} />}>
              {section.items.map((item) => {
                const Icon = MENU_ICONS[item.icon] ?? MENU_ICONS.dashboard;
                const labelId = `menu-item-${item.id}`;
                return (
                  <Stack key={item.id} direction="row" alignItems="center" spacing={2} sx={{ py: 1.25, opacity: item.enabled ? 1 : 0.6 }}>
                    <Icon color={item.enabled ? "primary" : "disabled"} />
                    <Box sx={{ flex: 1, minWidth: 0 }}>
                      <Typography id={labelId} variant="body2" fontWeight={600}>
                        {item.label}
                      </Typography>
                      <Typography variant="caption" color="text.secondary" sx={{ wordBreak: "break-all" }}>
                        {item.href}
                        {!item.enabled && ", turned off"}
                      </Typography>
                    </Box>
                    {item.permission === "super" && <Chip size="small" label="Super admins only" variant="outlined" />}
                    {item.locked ? (
                      <Typography variant="caption" color="text.secondary" sx={{ minWidth: 58, textAlign: "right" }}>
                        Always on
                      </Typography>
                    ) : (
                      <Switch
                        checked={item.enabled}
                        disabled={busy === item.id}
                        onChange={(e) => toggle(item, e.target.checked)}
                        slotProps={{ input: { "aria-labelledby": labelId } }}
                      />
                    )}
                  </Stack>
                );
              })}
            </Stack>
          </Paper>
        ))}
      </Stack>

      <Snackbar open={Boolean(notice)} autoHideDuration={3000} onClose={() => setNotice(null)} message={notice} />
    </>
  );
}
