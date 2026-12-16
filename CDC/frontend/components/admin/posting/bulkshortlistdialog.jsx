"use client";

import { useState } from "react";
import {
  Alert,
  Button,
  Checkbox,
  Dialog,
  DialogActions,
  DialogContent,
  DialogTitle,
  FormControl,
  FormControlLabel,
  InputLabel,
  MenuItem,
  Select,
  Stack,
  TextField,
  Typography,
} from "@mui/material";

import MatchReport from "@/components/shared/matchreport";
import { adminApi } from "@/lib/adminapi";
import { adminUpload } from "@/lib/adminupload";
import { UPLOADS } from "@/lib/constants";

// Roll numbers are upper-cased; email addresses are sent as typed (the API matches them case-insensitively).
export const splitIdentifiers = (text) =>
  text
    .split(/[\s,;]+/)
    .map((r) => r.trim())
    .filter(Boolean)
    .map((r) => (r.includes("@") ? r.toLowerCase() : r.toUpperCase()));

const SUBMIT_LABELS = { selected: "Add students to Shortlist", waitlisted: "Hold at current stage", rejected: "Remove from shortlist" };

/**
 * "Bulk Shortlist / Reject / Hold" for one stage (Superset parity S1.3). Writes DRAFT results through
 * POST …/rounds/{r}/results; unknown and withdrawn entries come back in `errors`, outside-the-pool entries in `warnings`
 * (or `errors` with the strict check on). Upgrade 4.11: the list is checked first (dry_run: the matching report and
 * nothing saved); the save button appears only after that check, and any change to the list asks for a new check.
 */
export default function BulkShortlistDialog({ postingId, round, open, onClose, onDone }) {
  const [result, setResult] = useState("selected");
  const [text, setText] = useState("");
  const [file, setFile] = useState(null);
  const [strict, setStrict] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState(null);
  const [check, setCheck] = useState(null);

  const entries = splitIdentifiers(text);
  // Unknown and duplicate entries are already in the matching report; only the strict-check refusals are new here.
  const reported = new Set([...(check?.match?.unknown ?? []), ...(check?.match?.duplicates ?? [])].map((e) => e.roll_no));
  const refused = (check?.errors ?? []).filter((e) => !reported.has(e.roll_no) && !reported.has(String(e.roll_no).toUpperCase()));
  const changed = (setter) => (value) => {
    setter(value);
    setCheck(null);
  };

  const close = () => {
    if (busy) return;
    setText("");
    setFile(null);
    setError(null);
    setCheck(null);
    onClose();
  };

  const submit = async (dryRun) => {
    setBusy(true);
    setError(null);
    try {
      const path = `/admin/postings/${postingId}/rounds/${round.id}/results`;
      let response;
      if (file) {
        const body = new FormData();
        body.append("file", file);
        body.append("result", result);
        body.append("strict", strict ? "1" : "0");
        body.append("dry_run", dryRun ? "1" : "0");
        response = await adminUpload(path, body);
      } else {
        response = await adminApi(path, { method: "POST", body: JSON.stringify({ roll_nos: entries, result, strict, dry_run: dryRun }) });
      }
      if (dryRun) {
        setCheck(response);
        return;
      }
      setCheck(null);
      setText("");
      setFile(null);
      onDone(response);
    } catch (e) {
      setError(e instanceof Error ? e.message : "Request failed.");
    } finally {
      setBusy(false);
    }
  };

  return (
    <Dialog open={open} onClose={close} maxWidth="sm" fullWidth>
      <DialogTitle>Bulk Shortlist / Reject / Hold — {round?.name}</DialogTitle>
      <DialogContent>
        <Stack spacing={2} sx={{ pt: 1 }}>
          {error && <Alert severity="error">{error}</Alert>}
          <FormControl size="small">
            <InputLabel id="bulk-kind">Mark students as</InputLabel>
            <Select labelId="bulk-kind" label="Mark students as" value={result} onChange={(e) => changed(setResult)(e.target.value)}>
              <MenuItem value="selected">Add to shortlist</MenuItem>
              <MenuItem value="waitlisted">Hold at current stage</MenuItem>
              <MenuItem value="rejected">Remove from shortlist</MenuItem>
            </Select>
          </FormControl>
          <TextField
            multiline
            minRows={5}
            label="Enter Roll nos or Email IDs"
            helperText="Separated by a new line, a comma or a space."
            value={text}
            disabled={Boolean(file)}
            onChange={(e) => changed(setText)(e.target.value)}
          />
          {!file && (
            <Typography variant="body2" color={entries.length ? "primary.main" : "text.secondary"} fontWeight={600}>
              You have entered {entries.length} roll no{entries.length === 1 ? "" : "s"}
            </Typography>
          )}
          <Button variant="outlined" component="label">
            {file ? file.name : "…or upload .xlsx/.csv (roll number or email, result)"}
            <input hidden type="file" accept={UPLOADS.spreadsheet_import.accept} onChange={(e) => changed(setFile)(e.target.files?.[0] ?? null)} />
          </Button>
          <FormControlLabel
            control={<Checkbox checked={strict} onChange={(e) => changed(setStrict)(e.target.checked)} />}
            label="Strict check on current stage (refuse students who are not in this stage's pool)"
          />
          <Typography variant="caption" color="text.secondary">
            Decisions are saved as drafts. Nobody sees them until you publish the stage. Unknown or withdrawn students are listed afterwards,
            never skipped silently.
          </Typography>
          {check && <MatchReport match={check.match} />}
          {refused.length > 0 && (
            <Alert severity="error">
              Not saved (strict check on current stage): {refused.map((e) => e.roll_no).join(", ")}
            </Alert>
          )}
        </Stack>
      </DialogContent>
      <DialogActions>
        <Button onClick={close} disabled={busy}>
          Cancel
        </Button>
        {check ? (
          <Button variant="contained" onClick={() => submit(false)} disabled={busy}>
            {SUBMIT_LABELS[result]}
          </Button>
        ) : (
          <Button variant="contained" onClick={() => submit(true)} disabled={busy || (!file && entries.length === 0)}>
            Check the list
          </Button>
        )}
      </DialogActions>
    </Dialog>
  );
}
