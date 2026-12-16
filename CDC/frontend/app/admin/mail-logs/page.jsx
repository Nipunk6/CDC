"use client";

import { useEffect, useState } from "react";
import {
  Alert,
  Button,
  Card,
  Chip,
  FormControl,
  InputLabel,
  LinearProgress,
  MenuItem,
  Pagination,
  Paper,
  Select,
  Stack,
  Table,
  TableBody,
  TableCell,
  TableContainer,
  TableHead,
  TableRow,
  TextField,
  Tooltip,
  Typography,
} from "@mui/material";
import FilterListIcon from "@mui/icons-material/FilterList";

import PageHeader from "@/components/shared/pageheader";
import { adminApi } from "@/lib/adminapi";
import { formatDateTime } from "@/lib/format";
import { statusColor } from "@/lib/statuscolors";

// Upgrade 2.5: every email the portal sent or tried to send (super admins only; GET /admin/mail-logs). Same list
// pattern as the Login Log, so admins find the filters where they expect them.

const STATUS = {
  sent: { label: "Sent", variant: "filled" },
  queued: { label: "Waiting to send", variant: "outlined" },
  failed: { label: "Failed", variant: "outlined" },
};

const EMPTY = { status: "", source: "", q: "", from: "", to: "" };
const FROM_TABLET = "@media (min-width:768px)";

const queryOf = (filters) => {
  const query = new URLSearchParams();
  Object.entries(filters).forEach(([key, value]) => value && query.set(key, value));
  return query;
};

export default function AdminMailLogsPage() {
  const [filters, setFilters] = useState(EMPTY);
  const [applied, setApplied] = useState(EMPTY);
  const [page, setPage] = useState(1);
  const [data, setData] = useState(null);
  const [error, setError] = useState(null);
  const [filtersOpen, setFiltersOpen] = useState(false);
  const filtersSet = Object.values(applied).filter(Boolean).length;

  useEffect(() => {
    let cancelled = false;
    const query = queryOf(applied);
    query.set("page", String(page));
    adminApi(`/admin/mail-logs?${query.toString()}`)
      .then((response) => {
        if (!cancelled) {
          setData(response);
          setError(null);
        }
      })
      .catch((e) => !cancelled && setError(e instanceof Error ? e.message : "Failed to load the mail log."));
    return () => {
      cancelled = true;
    };
  }, [applied, page]);

  const set = (key) => (e) => setFilters((f) => ({ ...f, [key]: e.target.value }));
  const rows = data?.mail_logs ?? [];

  return (
    <>
      <PageHeader
        title="Mail Log"
        subtitle="Every email the portal sent or tried to send: when, to whom, about what, why, and whether it went."
        backHref="/admin"
        backLabel="Back to Dashboard"
      />
      {error && (
        <Alert severity="error" sx={{ mb: 2 }} onClose={() => setError(null)}>
          {error}
        </Alert>
      )}

      <Paper sx={{ p: 2, mb: 2 }}>
        <Button
          variant="outlined"
          color="inherit"
          fullWidth
          startIcon={<FilterListIcon />}
          onClick={() => setFiltersOpen((open) => !open)}
          aria-expanded={filtersOpen}
          sx={{ display: "flex", justifyContent: "flex-start", [FROM_TABLET]: { display: "none" } }}
        >
          {filtersOpen ? "Hide filters" : filtersSet ? `Filters (${filtersSet} set)` : "Filters"}
        </Button>
        <Stack
          direction={{ xs: "column", lg: "row" }}
          spacing={1.5}
          component="form"
          onSubmit={(e) => {
            e.preventDefault();
            setPage(1);
            setApplied({ ...filters, q: filters.q.trim() });
            setFiltersOpen(false);
          }}
          sx={{ display: filtersOpen ? "flex" : "none", mt: filtersOpen ? 1.5 : 0, [FROM_TABLET]: { display: "flex", mt: 0 } }}
        >
          <FormControl size="small" sx={{ minWidth: 160 }}>
            <InputLabel id="ml-status">Status</InputLabel>
            <Select labelId="ml-status" label="Status" value={filters.status} onChange={set("status")}>
              <MenuItem value="">All</MenuItem>
              {Object.entries(STATUS).map(([value, { label }]) => (
                <MenuItem key={value} value={value}>
                  {label}
                </MenuItem>
              ))}
            </Select>
          </FormControl>
          <FormControl size="small" sx={{ minWidth: 220 }}>
            <InputLabel id="ml-source">Sent by</InputLabel>
            <Select labelId="ml-source" label="Sent by" value={filters.source} onChange={set("source")}>
              <MenuItem value="">Anything</MenuItem>
              {(data?.sources ?? []).map((source) => (
                <MenuItem key={source} value={source}>
                  {source}
                </MenuItem>
              ))}
            </Select>
          </FormControl>
          <TextField size="small" label="Recipient or subject" value={filters.q} onChange={set("q")} sx={{ flex: 1, minWidth: 180 }} />
          <TextField size="small" type="date" label="From" value={filters.from} onChange={set("from")} slotProps={{ inputLabel: { shrink: true } }} />
          <TextField size="small" type="date" label="To" value={filters.to} onChange={set("to")} slotProps={{ inputLabel: { shrink: true } }} />
          <Button type="submit" variant="contained">
            Filter
          </Button>
        </Stack>
      </Paper>

      <Card>
        {!data && <LinearProgress />}
        <TableContainer>
          <Table size="small" stickyHeader sx={{ minWidth: 720 }}>
            <TableHead>
              <TableRow>
                <TableCell>When</TableCell>
                <TableCell>To</TableCell>
                <TableCell>Subject</TableCell>
                <TableCell sx={{ display: { xs: "none", lg: "table-cell" } }}>Sent by</TableCell>
                <TableCell>Status</TableCell>
              </TableRow>
            </TableHead>
            <TableBody>
              {data && rows.length === 0 && (
                <TableRow>
                  <TableCell colSpan={5}>No emails match these filters.</TableCell>
                </TableRow>
              )}
              {rows.map((row) => {
                const status = STATUS[row.status] ?? STATUS.queued;
                const copies = [row.cc.length ? `CC: ${row.cc.join(", ")}` : "", row.bcc.length ? `BCC: ${row.bcc.join(", ")}` : ""].filter(Boolean);
                return (
                  <TableRow key={row.id} hover>
                    <TableCell sx={{ whiteSpace: "nowrap" }}>{formatDateTime(row.created_at)}</TableCell>
                    <TableCell sx={{ maxWidth: 260 }}>
                      <Typography variant="body2" sx={{ wordBreak: "break-all" }}>
                        {row.to}
                      </Typography>
                      {copies.map((line) => (
                        <Typography key={line} variant="caption" color="text.secondary" component="div" sx={{ wordBreak: "break-all" }}>
                          {line}
                        </Typography>
                      ))}
                    </TableCell>
                    <TableCell>{row.subject}</TableCell>
                    <TableCell sx={{ display: { xs: "none", lg: "table-cell" } }}>
                      <Typography variant="caption" color="text.secondary">
                        {row.source}
                      </Typography>
                    </TableCell>
                    <TableCell>
                      <Tooltip title={row.error ?? (row.status === "queued" && row.scheduled_for ? `Due ${formatDateTime(row.scheduled_for)}` : "")}>
                        <Chip size="small" color={statusColor(STATUS[row.status] ? row.status : "queued")} variant={status.variant} label={status.label} />
                      </Tooltip>
                    </TableCell>
                  </TableRow>
                );
              })}
            </TableBody>
          </Table>
        </TableContainer>
        {data?.meta && (
          <Stack direction={{ xs: "column", sm: "row" }} alignItems="center" justifyContent="space-between" spacing={1} sx={{ px: 2, py: 1.5 }}>
            <Typography variant="body2" color="text.secondary">
              {data.meta.total} email{data.meta.total === 1 ? "" : "s"}
            </Typography>
            {data.meta.last_page > 1 && <Pagination count={data.meta.last_page} page={page} onChange={(_e, v) => setPage(v)} color="primary" />}
          </Stack>
        )}
      </Card>
    </>
  );
}
