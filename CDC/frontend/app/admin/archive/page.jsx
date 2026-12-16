"use client";

import { useCallback, useEffect, useState } from "react";
import {
  Alert,
  Box,
  Button,
  Chip,
  Dialog,
  DialogActions,
  DialogContent,
  DialogTitle,
  LinearProgress,
  MenuItem,
  Paper,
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
import CheckCircleIcon from "@mui/icons-material/CheckCircle";
import DeleteForeverIcon from "@mui/icons-material/DeleteForeverOutlined";
import DownloadIcon from "@mui/icons-material/Download";
import RadioButtonUncheckedIcon from "@mui/icons-material/RadioButtonUnchecked";

import PageHeader from "@/components/shared/pageheader";
import { adminApi, adminDownload } from "@/lib/adminapi";
import { formatDate, formatDateTime } from "@/lib/format";

/**
 * Upgrade 4.12: Settings > Archive (super admins only). Make a ZIP of Excel sheets and uploaded files for a placement
 * and/or a date range, and download it. Nothing is deleted automatically: a placement's data can be deleted only
 * from the archive of that whole placement, after it was downloaded, with its name typed; the server takes a full
 * database backup first and deletes nothing if the backup fails. Accounts are never deleted.
 */
const EMPTY = { placement_cycle_id: "", from: "", to: "" };
const sizeOf = (bytes) => (bytes >= 1048576 ? `${(bytes / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`);
const wholeCycle = (a) => a.placement_cycle_id && !a.from_date && !a.to_date;

export default function AdminArchivePage() {
  const [data, setData] = useState(null);
  const [form, setForm] = useState(EMPTY);
  const [busy, setBusy] = useState(false);
  const [downloading, setDownloading] = useState(null);
  const [purging, setPurging] = useState(null);
  const [error, setError] = useState(null);
  const [success, setSuccess] = useState(null);

  const load = useCallback(async () => {
    try {
      setData(await adminApi("/admin/archives"));
    } catch (e) {
      setError(e instanceof Error ? e.message : "Could not load the archives.");
    }
  }, []);

  useEffect(() => {
    void load();
  }, [load]);

  const make = async (e) => {
    e.preventDefault();
    setBusy(true);
    setError(null);
    try {
      const body = Object.fromEntries(Object.entries(form).filter(([, value]) => value !== ""));
      const response = await adminApi("/admin/archives", { method: "POST", body: JSON.stringify(body) });
      setSuccess(response.message);
      setForm(EMPTY);
      await load();
    } catch (err) {
      setError(err instanceof Error ? err.message : "Could not make the archive.");
    } finally {
      setBusy(false);
    }
  };

  const download = async (archive) => {
    setDownloading(archive.id);
    try {
      await adminDownload(`/admin/archives/${archive.id}/download`, "cdc-archive.zip");
      await load(); // the server records a finished download
    } catch (e) {
      setError(e instanceof Error ? e.message : "Download failed.");
    } finally {
      setDownloading(null);
    }
  };

  const set = (key) => (e) => setForm((f) => ({ ...f, [key]: e.target.value }));
  const archives = data?.archives ?? [];

  return (
    <>
      <PageHeader
        title="Archive"
        subtitle="Download a placement's data, or everything in a date range, as a ZIP of Excel sheets and uploaded files."
        backHref="/admin"
        backLabel="Back to Dashboard"
      />
      {error && (
        <Alert severity="error" sx={{ mb: 2 }} onClose={() => setError(null)}>
          {error}
        </Alert>
      )}
      {success && (
        <Alert severity="success" sx={{ mb: 2 }} onClose={() => setSuccess(null)}>
          {success}
        </Alert>
      )}

      <Paper component="form" onSubmit={make} sx={{ p: 2.5, mb: 2 }}>
        <Typography variant="subtitle1" fontWeight={700}>
          Make an archive
        </Typography>
        <Typography variant="body2" color="text.secondary" sx={{ mb: 2 }}>
          Choose a placement, a date range, or both. With both, the archive keeps that placement&apos;s records from those dates.
        </Typography>
        <Stack direction={{ xs: "column", md: "row" }} spacing={1.5} alignItems={{ md: "center" }}>
          <TextField
            select
            size="small"
            label="Placement"
            value={form.placement_cycle_id}
            onChange={set("placement_cycle_id")}
            InputLabelProps={{ shrink: true }}
            SelectProps={{ displayEmpty: true }}
            sx={{ minWidth: 260 }}
          >
            <MenuItem value="">Any placement</MenuItem>
            {(data?.cycles ?? []).map((c) => (
              <MenuItem key={c.id} value={String(c.id)}>
                {c.name}
                {c.status === "closed" ? " (closed)" : ""}
              </MenuItem>
            ))}
          </TextField>
          <TextField size="small" type="date" label="From" value={form.from} onChange={set("from")} InputLabelProps={{ shrink: true }} />
          <TextField size="small" type="date" label="To" value={form.to} onChange={set("to")} InputLabelProps={{ shrink: true }} />
          <Button type="submit" variant="contained" disabled={busy || (!form.placement_cycle_id && !(form.from && form.to))}>
            {busy ? "Making the archive…" : "Make archive"}
          </Button>
        </Stack>
        {busy && <LinearProgress sx={{ mt: 2 }} />}
      </Paper>

      <Paper sx={{ p: 2.5 }}>
        <Typography variant="subtitle1" fontWeight={700} gutterBottom>
          Archives
        </Typography>
        {!data && !error && <LinearProgress />}
        {data && archives.length === 0 && (
          <Typography variant="body2" color="text.secondary">
            No archive yet. Make one above, then download it.
          </Typography>
        )}
        {archives.length > 0 && (
          <TableContainer sx={{ border: 1, borderColor: "divider", borderRadius: 1 }}>
            <Table size="small">
              <TableHead>
                <TableRow>
                  <TableCell>Covers</TableCell>
                  <TableCell sx={{ display: { xs: "none", md: "table-cell" } }}>Made</TableCell>
                  <TableCell sx={{ display: { xs: "none", sm: "table-cell" } }}>Size</TableCell>
                  <TableCell>Downloaded</TableCell>
                  <TableCell align="right" />
                </TableRow>
              </TableHead>
              <TableBody>
                {archives.map((a) => (
                  <TableRow key={a.id} hover>
                    <TableCell>
                      <Typography variant="body2" fontWeight={600}>
                        {a.cycle_name ?? "Every placement"}
                      </Typography>
                      {a.from_date && (
                        <Typography variant="caption" color="text.secondary">
                          {formatDate(a.from_date)} to {formatDate(a.to_date)}
                        </Typography>
                      )}
                    </TableCell>
                    <TableCell sx={{ display: { xs: "none", md: "table-cell" } }}>
                      <Typography variant="body2">{formatDateTime(a.created_at)}</Typography>
                      <Typography variant="caption" color="text.secondary">
                        {a.created_by ?? "—"}
                      </Typography>
                    </TableCell>
                    <TableCell sx={{ display: { xs: "none", sm: "table-cell" } }}>
                      {sizeOf(a.size)} · {a.files} files
                    </TableCell>
                    <TableCell>
                      {a.purged_at ? (
                        <Chip size="small" label={`Data deleted ${formatDate(a.purged_at)}`} />
                      ) : a.downloaded_at ? (
                        formatDateTime(a.downloaded_at)
                      ) : (
                        <Typography variant="body2" color="text.secondary">
                          Not yet
                        </Typography>
                      )}
                    </TableCell>
                    <TableCell align="right" sx={{ whiteSpace: "nowrap" }}>
                      <Button size="small" startIcon={<DownloadIcon />} disabled={downloading === a.id} onClick={() => download(a)}>
                        Download
                      </Button>
                      {wholeCycle(a) && !a.purged_at && (
                        <Button size="small" color="error" startIcon={<DeleteForeverIcon />} onClick={() => setPurging(a)}>
                          Delete data
                        </Button>
                      )}
                    </TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          </TableContainer>
        )}
      </Paper>

      <PurgeDialog
        archive={purging}
        cycle={data?.cycles?.find((c) => c.id === purging?.placement_cycle_id)}
        onClose={() => setPurging(null)}
        onDone={async (message) => {
          setPurging(null);
          setSuccess(message);
          await load();
        }}
      />
    </>
  );
}

function Step({ done, children }) {
  return (
    <Stack direction="row" spacing={1} alignItems="flex-start">
      {done ? <CheckCircleIcon color="success" fontSize="small" /> : <RadioButtonUncheckedIcon color="disabled" fontSize="small" />}
      <Typography variant="body2" color={done ? "text.primary" : "text.secondary"}>
        {children}
      </Typography>
    </Stack>
  );
}

function PurgeDialog({ archive, cycle, onClose, onDone }) {
  const [name, setName] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState(null);

  useEffect(() => {
    setName("");
    setError(null);
  }, [archive?.id]);

  if (!archive) return null;
  const closed = cycle?.status === "closed";
  const typed = name.trim() === archive.cycle_name;

  const purge = async () => {
    setBusy(true);
    setError(null);
    try {
      const response = await adminApi(`/admin/archives/${archive.id}/purge`, { method: "POST", body: JSON.stringify({ confirm_name: name.trim() }) });
      await onDone(response.message);
    } catch (e) {
      setError(e instanceof Error ? e.message : "Nothing was deleted.");
    } finally {
      setBusy(false);
    }
  };

  return (
    <Dialog open onClose={() => !busy && onClose()} maxWidth="sm" fullWidth>
      <DialogTitle>Delete the data of {archive.cycle_name}?</DialogTitle>
      <DialogContent>
        <Stack spacing={2}>
          {error && <Alert severity="error">{error}</Alert>}
          <Stack spacing={1}>
            <Step done>This archive covers the whole placement.</Step>
            <Step done={Boolean(archive.downloaded_at)}>
              {archive.downloaded_at ? `Downloaded ${formatDateTime(archive.downloaded_at)}.` : "Download this archive first."}
            </Step>
            <Step done={closed}>{closed ? "The placement is closed." : "Close the placement first."}</Step>
            <Step done={typed}>Type the placement&apos;s name below.</Step>
          </Stack>
          <Box sx={{ borderLeft: 3, borderColor: "error.main", pl: 1.5 }}>
            <Typography variant="body2">
              Deleted for good: this placement&apos;s job profiles, applications, stage results, offers, blocks, enrolments, SCPT and uploaded
              files.
            </Typography>
            <Typography variant="body2" sx={{ mt: 0.5 }}>
              Kept: every student, company and staff account, and everything in other placements.
            </Typography>
            <Typography variant="body2" sx={{ mt: 0.5 }}>
              A full database backup is taken just before. If the backup fails, nothing is deleted.
            </Typography>
          </Box>
          <TextField
            label="Placement name"
            placeholder={archive.cycle_name}
            value={name}
            onChange={(e) => setName(e.target.value)}
            disabled={busy || !archive.can_purge}
            autoComplete="off"
          />
        </Stack>
        {busy && <LinearProgress sx={{ mt: 2 }} />}
      </DialogContent>
      <DialogActions>
        <Button onClick={onClose} disabled={busy}>
          Cancel
        </Button>
        <Tooltip title={archive.can_purge ? "" : "Every step above must be done first."}>
          <span>
            <Button variant="contained" color="error" onClick={purge} disabled={busy || !archive.can_purge || !typed}>
              {busy ? "Backing up, then deleting…" : "Delete this placement's data"}
            </Button>
          </span>
        </Tooltip>
      </DialogActions>
    </Dialog>
  );
}
