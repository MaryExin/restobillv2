/* eslint-disable react/prop-types */
import { useCallback, useEffect, useMemo, useState } from "react";
import { FaBroom, FaSpinner } from "react-icons/fa";
import { ROOM_STATUS_CODES, formatDateTime, frontDeskGet, roomStatusCode, todayKey } from "./frontDeskUtils";
import { Button, Card, ErrorBox, Label, Muted, fieldClass, fieldStyle } from "./FrontDeskUi";
import RoomStatusModal from "./RoomStatusModal";

export const StatusCodeBadge = ({ code, small }) => {
  const tone = ROOM_STATUS_CODES[code] || ROOM_STATUS_CODES.VC;
  return (
    <span
      title={tone.label}
      className={`inline-flex items-center rounded-md border font-[Poppins-Bold] ${small ? "px-1.5 py-0 text-[10px]" : "px-2 py-0.5 text-[11px]"}`}
      style={{ color: tone.color, backgroundColor: tone.background, borderColor: tone.border }}
    >
      {code}
    </span>
  );
};

/** Rooms by status with bulk status changes, plus the status change log. */
const HousekeepingTab = ({ apiHost, setup, reloadKey, onNotice }) => {
  const [filter, setFilter] = useState("ALL");
  const [selected, setSelected] = useState([]);
  const [changing, setChanging] = useState(null); // { rooms, currentStatus }
  const [from, setFrom] = useState(todayKey());
  const [to, setTo] = useState(todayKey());
  const [log, setLog] = useState([]);
  const [logLoading, setLogLoading] = useState(false);
  const [error, setError] = useState("");

  const roomInfo = setup?.room_info || {};
  const occupiedRooms = useMemo(() => {
    const map = {};
    (setup?.in_house || []).forEach((stay) => {
      map[stay.room_name] = stay;
    });
    return map;
  }, [setup]);

  const rows = useMemo(
    () =>
      (setup?.rooms || []).flatMap((group) =>
        group.rooms.map((room) => {
          const info = roomInfo[room] || {};
          const stay = occupiedRooms[room];
          return {
            room,
            floor: group.floor,
            info,
            stay,
            code: roomStatusCode(info.hk_status, Boolean(stay)),
          };
        }),
      ),
    [setup, roomInfo, occupiedRooms],
  );

  const counts = useMemo(() => {
    const map = {};
    rows.forEach((row) => {
      map[row.code] = (map[row.code] || 0) + 1;
    });
    return map;
  }, [rows]);

  const visible = filter === "ALL" ? rows : rows.filter((row) => row.code === filter);
  const toggle = (room) =>
    setSelected((prev) => (prev.includes(room) ? prev.filter((r) => r !== room) : [...prev, room]));

  const loadLog = useCallback(async () => {
    setLogLoading(true);
    try {
      setLog(await frontDeskGet(apiHost, { view: "room_log", from, to }));
      setError("");
    } catch (err) {
      setError(err.message);
    } finally {
      setLogLoading(false);
    }
  }, [apiHost, from, to]);

  useEffect(() => {
    loadLog();
  }, [loadLog, reloadKey]);

  return (
    <div className="space-y-5">
      <Card>
        <div className="mb-3 flex flex-wrap items-center justify-between gap-3">
          <div>
            <p className="flex items-center gap-2 font-[Poppins-SemiBold] text-[16px]"><FaBroom /> Room Status</p>
            <Muted>Select rooms, then mark them Clean, Inspected, Dirty or Out of Order.</Muted>
          </div>
          <div className="flex flex-wrap gap-2">
            <Button onClick={() => setSelected(visible.map((row) => row.room))} disabled={!visible.length}>Select shown</Button>
            <Button onClick={() => setSelected([])} disabled={!selected.length}>Clear</Button>
            <Button
              variant="primary"
              disabled={!selected.length}
              onClick={() => setChanging({ rooms: selected, currentStatus: selected.length === 1 ? roomInfo[selected[0]]?.hk_status : "" })}
            >
              Change status ({selected.length})
            </Button>
          </div>
        </div>

        <div className="mb-4 flex flex-wrap gap-2">
          {["ALL", ...Object.keys(ROOM_STATUS_CODES)].map((code) => (
            <button
              key={code}
              type="button"
              onClick={() => setFilter(code)}
              className="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 font-[Poppins-SemiBold] text-[12px]"
              style={{
                borderColor: filter === code ? "var(--app-accent)" : "var(--app-border)",
                backgroundColor: filter === code ? "var(--app-surface)" : "transparent",
              }}
            >
              {code === "ALL" ? "All" : <StatusCodeBadge code={code} small />}
              <span>{code === "ALL" ? rows.length : `${ROOM_STATUS_CODES[code].label} · ${counts[code] || 0}`}</span>
            </button>
          ))}
        </div>

        {visible.length === 0 ? (
          <Muted>No rooms with this status.</Muted>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full min-w-[640px] text-left font-[Poppins-Regular] text-[13px]">
              <thead>
                <tr className="font-[Poppins-SemiBold] text-[11px] uppercase tracking-[0.1em]" style={{ color: "var(--app-muted-text)" }}>
                  <th className="w-8 px-3 py-2" />
                  <th className="px-3 py-2">Room</th>
                  <th className="px-3 py-2">Type</th>
                  <th className="px-3 py-2">Status</th>
                  <th className="px-3 py-2">Guest</th>
                  <th className="px-3 py-2">Last change</th>
                  <th className="px-3 py-2" />
                </tr>
              </thead>
              <tbody>
                {visible.map((row) => (
                  <tr key={row.room} className="border-t" style={{ borderColor: "var(--app-border)" }}>
                    <td className="px-3 py-2">
                      <input type="checkbox" checked={selected.includes(row.room)} onChange={() => toggle(row.room)} aria-label={`Select ${row.room}`} />
                    </td>
                    <td className="px-3 py-2 font-[Poppins-SemiBold]">{row.room} <Muted>· {row.floor}</Muted></td>
                    <td className="px-3 py-2">{row.info.type_name || <Muted>—</Muted>}</td>
                    <td className="px-3 py-2">
                      <span className="inline-flex items-center gap-2">
                        <StatusCodeBadge code={row.code} />
                        <span>{ROOM_STATUS_CODES[row.code].label}</span>
                      </span>
                      {row.info.hk_remarks ? <span className="block text-[11px]" style={{ color: "var(--app-muted-text)" }}>{row.info.hk_remarks}</span> : null}
                    </td>
                    <td className="px-3 py-2">{row.stay ? `${row.stay.guest_name} (${row.stay.folio_no})` : ""}</td>
                    <td className="px-3 py-2 text-[12px]">
                      {row.info.status_updated_at ? `${formatDateTime(row.info.status_updated_at)} · ${row.info.status_updated_by}` : <Muted>—</Muted>}
                    </td>
                    <td className="px-3 py-2 text-right">
                      <Button onClick={() => setChanging({ rooms: [row.room], currentStatus: row.info.hk_status || "Clean" })}>Change</Button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </Card>

      <Card>
        <div className="mb-3 flex flex-wrap items-end justify-between gap-3">
          <div>
            <p className="font-[Poppins-SemiBold] text-[16px]">Room Status Log</p>
            <Muted>Every status change: check-outs and room moves turn rooms Dirty automatically.</Muted>
          </div>
          <div className="flex items-end gap-2">
            <div>
              <Label htmlFor="hk-from">From</Label>
              <input id="hk-from" type="date" value={from} onChange={(e) => setFrom(e.target.value)} className={fieldClass} style={fieldStyle(false)} />
            </div>
            <div>
              <Label htmlFor="hk-to">To</Label>
              <input id="hk-to" type="date" value={to} onChange={(e) => setTo(e.target.value)} className={fieldClass} style={fieldStyle(false)} />
            </div>
          </div>
        </div>
        <ErrorBox message={error} />
        {logLoading && log.length === 0 ? (
          <Muted className="flex items-center gap-2"><FaSpinner className="animate-spin" /> Loading…</Muted>
        ) : log.length === 0 ? (
          <Muted>No status changes for these dates.</Muted>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full min-w-[620px] text-left font-[Poppins-Regular] text-[13px]">
              <thead>
                <tr className="font-[Poppins-SemiBold] text-[11px] uppercase tracking-[0.1em]" style={{ color: "var(--app-muted-text)" }}>
                  <th className="px-3 py-2">Date</th>
                  <th className="px-3 py-2">Room</th>
                  <th className="px-3 py-2">Change</th>
                  <th className="px-3 py-2">Remarks</th>
                  <th className="px-3 py-2">By</th>
                </tr>
              </thead>
              <tbody>
                {log.map((row, i) => (
                  <tr key={i} className="border-t" style={{ borderColor: "var(--app-border)" }}>
                    <td className="px-3 py-2">{formatDateTime(row.changed_at)}</td>
                    <td className="px-3 py-2 font-[Poppins-SemiBold]">{row.room_name}</td>
                    <td className="px-3 py-2">{row.from_status || "—"} → {row.to_status}</td>
                    <td className="px-3 py-2">{row.remarks || ""}</td>
                    <td className="px-3 py-2">{row.changed_by}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </Card>

      {changing ? (
        <RoomStatusModal
          apiHost={apiHost}
          rooms={changing.rooms}
          currentStatus={changing.currentStatus}
          onClose={() => setChanging(null)}
          onSaved={(message) => {
            setChanging(null);
            setSelected([]);
            onNotice(message);
          }}
        />
      ) : null}
    </div>
  );
};

export default HousekeepingTab;
