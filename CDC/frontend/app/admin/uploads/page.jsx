"use client";

import { useEffect, useState } from "react";
import {
  Alert,
  Button,
  Card,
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
  Typography,
} from "@mui/material";
import DownloadIcon from "@mui/icons-material/Download";
import FilterListIcon from "@mui/icons-material/FilterList";

import PageHeader from "@/components/shared/pageheader";
import { adminApi, adminDownload } from "@/lib/adminapi";
import { formatDateTime } from "@/lib/format";

// Upgrade 2.7: every uploaded file, with the original kept for download (super admins only; GET /admin/uploads).
// Same list pattern as the Login Log and Mail Log. Each download is recorded in the Audit Log.

const EMPTY = { type: "", q: "", from: "", to: "" };
const FROM_TABLET = "@media (min-width:768px)";
const ROLE_LABELS = { student: "Student", company: "Recruiter", admin: "Admin", mentor: "Mentor" };

const queryOf = (filters) => {
  const query = new URLSearchParams();
  Object.entries(filters).forEach(([key, value]) => value && query.set(key, value));
  return query;
};

const sizeOf = (bytes) => (bytes >= 1048576 ? `${(bytes / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`);

export default function AdminUploadLogPage() {
  const [filters, setFilters] = useState(EMPTY);
  const [applied, setApplied] = useState(EMPTY);
  const [page, setPage] = useState(1);
  const [data, setData] = useState(null);
  const [error, setError] = useState(null);
  const [downloading, setDownloading] = useState(null);
  const [filtersOpen, setFiltersOpen] = useState(false);
  const filtersSet = Object.values(applied).filter(Boolean).length;

  useEffect(() => {
    let cancelled = false;
    const query = queryOf(applied);
    query.set("page", String(page));
    adminApi(`/admin/uploads?${query.toString()}`)
      .then((response) => {
        if (!cancelled) {
          setData(response);
          setError(null);
        }
      })
      .catch((e) => !cancelled && setError(e instanceof Error ? e.message : "Failed to load the upload log."));
    return () => {
      cancelled = true;
    };
  }, [applied, page]);

  const set = (key) => (e) => setFilters((f) => ({ ...f, [key]: e.target.value }));
  const download = async (row) => {
    setDownloading(row.id);
    try {
      await adminDownload(`/admin/uploads/${row.id}/download`, row.original_name);
    } catch (e) {
      setError(e instanceof Error ? e.message : "Download failed.");
    } finally {
      setDownloading(null);
    }
  };
  const rows = data?.uploads ?? [];

  return (
    <>
      <PageHeader
        title="Upload Log"
        subtitle="Every file uploaded to the portal: who uploaded it, when, and what it was for. Download the original as it was uploaded."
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
          <FormControl size="small" sx={{ minWidth: 220 }}>
            <InputLabel id="ul-type">File type</InputLabel>
            <Select labelId="ul-type" label="File type" value={filters.type} onChange={set("type")}>
              <MenuItem value="">All</MenuItem>
              {(data?.types ?? []).map((type) => (
                <MenuItem key={type.value} value={type.value}>
                  {type.label}
                </MenuItem>
              ))}
            </Select>
          </FormControl>
          <TextField size="small" label="File name, purpose or uploader" value={filters.q} onChange={set("q")} sx={{ flex: 1, minWidth: 200 }} />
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
                <TableCell>File</TableCell>
                <TableCell>For</TableCell>
                <TableCell>Uploaded by</TableCell>
                <TableCell align="right">Original</TableCell>
              </TableRow>
            </TableHead>
            <TableBody>
              {data && rows.length === 0 && (
                <TableRow>
                  <TableCell colSpan={5}>No uploads match these filters.</TableCell>
                </TableRow>
              )}
              {rows.map((row) => (
                <TableRow key={row.id} hover>
                  <TableCell sx={{ whiteSpace: "nowrap" }}>{formatDateTime(row.created_at)}</TableCell>
                  <TableCell sx={{ maxWidth: 260 }}>
                    <Typography variant="body2" fontWeight={600} sx={{ wordBreak: "break-all" }}>
                      {row.original_name}
                    </Typography>
                    <Typography variant="caption" color="text.secondary">
                      {row.type_label}, {sizeOf(row.size)}
                    </Typography>
                  </TableCell>
                  <TableCell>{row.purpose}</TableCell>
                  <TableCell>
                    {row.uploaded_by ? (
                      <>
                        <Typography variant="body2">{row.uploaded_by.name}</Typography>
                        <Typography variant="caption" color="text.secondary" sx={{ wordBreak: "break-all" }}>
                          {row.uploaded_by.email}
                          {ROLE_LABELS[row.uploaded_by.role] ? `, ${ROLE_LABELS[row.uploaded_by.role]}` : ""}
                        </Typography>
                      </>
                    ) : (
                      <Typography variant="body2" color="text.secondary">
                        Not signed in (registration form)
                      </Typography>
                    )}
                  </TableCell>
                  <TableCell align="right">
                    <Button
                      size="small"
                      startIcon={<DownloadIcon />}
                      onClick={() => download(row)}
                      disabled={downloading === row.id}
                      aria-label={`Download ${row.original_name}`}
                    >
                      Download
                    </Button>
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </TableContainer>
        {data?.meta && (
          <Stack direction={{ xs: "column", sm: "row" }} alignItems="center" justifyContent="space-between" spacing={1} sx={{ px: 2, py: 1.5 }}>
            <Typography variant="body2" color="text.secondary">
              {data.meta.total} upload{data.meta.total === 1 ? "" : "s"}
            </Typography>
            {data.meta.last_page > 1 && <Pagination count={data.meta.last_page} page={page} onChange={(_e, v) => setPage(v)} color="primary" />}
          </Stack>
        )}
      </Card>
    </>
  );
}
