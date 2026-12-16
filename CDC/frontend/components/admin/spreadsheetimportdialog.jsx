"use client";

import { useEffect, useState } from "react";
import {
  Alert,
  Box,
  Button,
  Dialog,
  DialogActions,
  DialogContent,
  DialogTitle,
  FormControl,
  InputLabel,
  MenuItem,
  Select,
  Stack,
  Table,
  TableBody,
  TableCell,
  TableContainer,
  TableHead,
  TableRow,
  Typography,
} from "@mui/material";
import DownloadIcon from "@mui/icons-material/Download";
import UploadFileIcon from "@mui/icons-material/UploadFile";

import { adminDownload } from "@/lib/adminapi";
import { adminUpload } from "@/lib/adminupload";
import { UPLOADS } from "@/lib/constants";

// Upload an .xlsx/.csv, optionally preview with ?dry_run=1, then run for real and show the per-row report.
// `batchOptions` (years) adds the optional "Select student batch" pre-selection, sent as `default_batch` (S5.6).
export default function SpreadsheetImportDialog({
  open,
  onClose,
  onDone,
  title,
  description,
  endpoint,
  templatePath,
  templateName,
  dryRun = false,
  batchOptions = null,
}) {
  const [file, setFile] = useState(null);
  const [batch, setBatch] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState(null);
  const [report, setReport] = useState(null);
  const [previewed, setPreviewed] = useState(false);

  useEffect(() => {
    if (open) {
      setFile(null);
      setBatch("");
      setError(null);
      setReport(null);
      setPreviewed(false);
    }
  }, [open]);

  const run = async (isDryRun) => {
    if (!file) {
      setError("Choose a file first.");
      return;
    }
    setBusy(true);
    setError(null);
    const body = new FormData();
    body.append("file", file);
    if (isDryRun) body.append("dry_run", "1");
    if (batchOptions && batch) body.append("default_batch", batch);
    try {
      const response = await adminUpload(endpoint, body);
      setReport(response);
      if (isDryRun) {
        setPreviewed(true);
      } else {
        onDone?.(response);
      }
    } catch (e) {
      setError(e instanceof Error ? e.message : "Upload failed.");
    } finally {
      setBusy(false);
    }
  };

  const errors = report?.errors ?? [];
  const finished = report && report.dry_run === false;

  return (
    <Dialog open={open} onClose={() => !busy && onClose()} maxWidth="md" fullWidth>
      <DialogTitle>{title}</DialogTitle>
      <DialogContent dividers>
        <Stack spacing={2}>
          {description && (
            <Typography variant="body2" color="text.secondary">
              {description}
            </Typography>
          )}
          {templatePath && (
            <Box>
              <Button
                size="small"
                startIcon={<DownloadIcon />}
                onClick={() => adminDownload(templatePath, templateName).catch((e) => setError(e.message))}
              >
                Download template
              </Button>
            </Box>
          )}
          {batchOptions && (
            <FormControl size="small" sx={{ maxWidth: 320 }}>
              <InputLabel id="sid-batch">Select student batch</InputLabel>
              <Select
                labelId="sid-batch"
                label="Select student batch"
                value={batch}
                disabled={busy}
                onChange={(event) => {
                  setBatch(event.target.value);
                  setReport(null);
                  setPreviewed(false);
                }}
              >
                <MenuItem value="">None (use the file&apos;s batch column)</MenuItem>
                {batchOptions.map((year) => (
                  <MenuItem key={year} value={String(year)}>
                    {year} Passout Batch
                  </MenuItem>
                ))}
              </Select>
            </FormControl>
          )}
          <Stack direction={{ xs: "column", sm: "row" }} spacing={1.5} alignItems={{ sm: "center" }}>
            <Button variant="outlined" component="label" startIcon={<UploadFileIcon />} disabled={busy}>
              Choose file
              <input
                hidden
                type="file"
                accept={UPLOADS.spreadsheet_import.accept}
                onChange={(event) => {
                  setFile(event.target.files?.[0] ?? null);
                  setReport(null);
                  setPreviewed(false);
                }}
              />
            </Button>
            <Typography variant="body2" color="text.secondary" sx={{ wordBreak: "break-all" }}>
              {file ? file.name : `No file chosen (.xlsx, .xls or .csv, max ${UPLOADS.spreadsheet_import.maxMb} MB)`}
            </Typography>
          </Stack>

          {error && <Alert severity="error">{error}</Alert>}
          {report && (
            <Alert severity={errors.length ? "warning" : "success"}>{report.message}</Alert>
          )}

          {errors.length > 0 && (
            <TableContainer sx={{ maxHeight: 320, border: 1, borderColor: "divider", borderRadius: 1 }}>
              <Table size="small" stickyHeader>
                <TableHead>
                  <TableRow>
                    <TableCell>Row</TableCell>
                    <TableCell>Roll Number</TableCell>
                    <TableCell>Field</TableCell>
                    <TableCell>Problem</TableCell>
                  </TableRow>
                </TableHead>
                <TableBody>
                  {errors.map((item, index) => (
                    <TableRow key={`${item.row}-${item.field}-${index}`}>
                      <TableCell>{item.row ?? "—"}</TableCell>
                      <TableCell>{item.roll_no || "—"}</TableCell>
                      <TableCell>{item.field ?? "—"}</TableCell>
                      <TableCell>{item.reason}</TableCell>
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
            </TableContainer>
          )}
        </Stack>
      </DialogContent>
      <DialogActions>
        <Button onClick={onClose} disabled={busy}>
          {finished ? "Close" : "Cancel"}
        </Button>
        {dryRun && !finished && (
          <Button onClick={() => run(true)} disabled={busy || !file}>
            {busy && !previewed ? "Checking..." : "Check file"}
          </Button>
        )}
        {!finished && (
          <Button
            variant="contained"
            onClick={() => run(false)}
            disabled={busy || !file || (dryRun && (!previewed || (report?.valid_rows ?? 0) === 0))}
          >
            {dryRun && previewed ? `Import ${report?.valid_rows ?? 0} row(s)` : "Upload"}
          </Button>
        )}
      </DialogActions>
    </Dialog>
  );
}
