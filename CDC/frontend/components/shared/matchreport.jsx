"use client";

import { Alert, AlertTitle, Box, Typography } from "@mui/material";

const FIELD_LABELS = { name: "Name", branch: "Branch" };
const at = (row) => (row ? ` (row ${row})` : "");

/**
 * Upgrade 4.11: the matching check of an uploaded roll list against the previous stage and the students' records
 * (App\Services\UploadMatchService). Shown before anything is saved; the backend decides every line.
 */
export default function MatchReport({ match }) {
  if (!match) return null;

  const groups = [
    {
      title: "Not in the previous stage, now added",
      items: match.added_since_previous.map((a) => `${a.roll_no}${a.name ? ` – ${a.name}` : ""}${at(a.row)}`),
    },
    { title: "Unknown or invalid", items: match.unknown.map((u) => `${u.roll_no}${at(u.row)}: ${u.reason}`) },
    { title: "Listed more than once", items: match.duplicates.map((d) => (d.row ? `${d.roll_no} (row ${d.row}), first listed in row ${d.first_row}` : d.roll_no)) },
    {
      title: "Does not match the student's record",
      items: match.mismatches.map((m) => `${m.roll_no}${at(m.row)}: ${FIELD_LABELS[m.field] ?? m.field} is "${m.in_file}" in the file, "${m.on_record}" on record`),
    },
  ].filter((group) => group.items.length > 0);

  return (
    <Alert severity={match.clean ? "success" : "warning"} variant="outlined">
      <AlertTitle sx={{ fontWeight: 700 }}>Matching check</AlertTitle>
      <Typography variant="body2">
        {match.clean
          ? `All ${match.matched} student(s) match the previous stage and their records.`
          : `${match.matched} of ${match.rows} student(s) match the previous stage. Check the lines below before you save.`}
      </Typography>
      {groups.map((group) => (
        <Box key={group.title} sx={{ mt: 1.25 }}>
          <Typography variant="body2" fontWeight={700}>
            {group.title} ({group.items.length})
          </Typography>
          <Box component="ul" sx={{ m: 0, pl: 2.5, maxHeight: 140, overflowY: "auto" }}>
            {group.items.map((item, i) => (
              <li key={i}>
                <Typography variant="body2">{item}</Typography>
              </li>
            ))}
          </Box>
        </Box>
      ))}
    </Alert>
  );
}
