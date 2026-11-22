/* eslint-disable react/prop-types */
import { useMemo, useState } from "react";
import { FaBed, FaEdit, FaPlus, FaSpinner } from "react-icons/fa";
import { frontDeskPost, peso } from "./frontDeskUtils";
import { Button, Card, ErrorBox, Label, Modal, Muted, StatusPill, fieldClass, fieldStyle } from "./FrontDeskUi";

const EMPTY_TYPE = { type_code: "", type_name: "", default_rate: "", max_guests: "2", description: "", status: "Active" };

const RoomTypeModal = ({ apiHost, roomType, onClose, onSaved }) => {
  const [form, setForm] = useState(() =>
    roomType
      ? {
          type_code: roomType.type_code,
          type_name: roomType.type_name,
          default_rate: String(roomType.default_rate),
          max_guests: String(roomType.max_guests),
          description: roomType.description || "",
          status: roomType.status,
        }
      : EMPTY_TYPE,
  );
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const set = (key) => (e) => {
    setError("");
    setForm((prev) => ({ ...prev, [key]: key === "type_code" ? e.target.value.toUpperCase() : e.target.value }));
  };

  const submit = async () => {
    setBusy(true);
    try {
      const { message } = await frontDeskPost(apiHost, { action: "save_room_type", id: roomType?.id, ...form });
      onSaved(message);
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy(false);
    }
  };

  return (
    <Modal
      title={roomType ? `Edit ${roomType.type_name}` : "New Room Type"}
      subtitle="The rate is filled in at check-in (it can still be changed per guest)."
      onClose={onClose}
      busy={busy}
      width="max-w-lg"
      footer={
        <>
          <Button onClick={onClose} disabled={busy}>Cancel</Button>
          <Button variant="primary" onClick={submit} disabled={busy}>
            {busy ? <FaSpinner className="animate-spin" /> : null} Save
          </Button>
        </>
      }
    >
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-[120px_1fr]">
        <div>
          <Label htmlFor="rt-code">Code</Label>
          <input id="rt-code" maxLength={20} value={form.type_code} onChange={set("type_code")} placeholder="STD" className={fieldClass} style={fieldStyle(false)} />
        </div>
        <div>
          <Label htmlFor="rt-name">Name</Label>
          <input id="rt-name" maxLength={100} value={form.type_name} onChange={set("type_name")} placeholder="Standard Room" className={fieldClass} style={fieldStyle(false)} />
        </div>
        <div>
          <Label htmlFor="rt-max">Max guests</Label>
          <input id="rt-max" type="number" min="1" max="50" value={form.max_guests} onChange={set("max_guests")} className={fieldClass} style={fieldStyle(false)} />
        </div>
        <div>
          <Label htmlFor="rt-rate" hint="per night, VAT incl.">Rate</Label>
          <input id="rt-rate" type="number" min="0" step="0.01" value={form.default_rate} onChange={set("default_rate")} placeholder="1800" className={fieldClass} style={fieldStyle(false)} />
        </div>
        <div className="sm:col-span-2">
          <Label htmlFor="rt-desc" hint="optional">Description</Label>
          <input id="rt-desc" maxLength={300} value={form.description} onChange={set("description")} placeholder="e.g. 1 queen bed, aircon, TV" className={fieldClass} style={fieldStyle(false)} />
        </div>
        <div>
          <Label htmlFor="rt-status">Status</Label>
          <select id="rt-status" value={form.status} onChange={set("status")} className={fieldClass} style={fieldStyle(false)}>
            <option value="Active">Active</option>
            <option value="Inactive">Inactive</option>
          </select>
        </div>
      </div>
      <ErrorBox message={error} />
    </Modal>
  );
};

/** Room types (rate, capacity) and which room has which type. Rooms with a type are the hotel rooms. */
const RoomSetupTab = ({ apiHost, setup, onNotice }) => {
  const [editing, setEditing] = useState(null); // null | {} | type
  const [selected, setSelected] = useState([]);
  const [assignType, setAssignType] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");

  const types = setup?.room_types || [];
  const roomInfo = setup?.room_info || {};
  const occupied = useMemo(() => new Set((setup?.in_house || []).map((stay) => stay.room_name)), [setup]);
  const toggle = (room) =>
    setSelected((prev) => (prev.includes(room) ? prev.filter((r) => r !== room) : [...prev, room]));

  const assign = async () => {
    if (!selected.length) return;
    setBusy(true);
    setError("");
    try {
      const { message } = await frontDeskPost(apiHost, {
        action: "assign_rooms",
        room_names: selected,
        room_type_id: Number(assignType) || 0,
      });
      setSelected([]);
      onNotice(message);
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="space-y-5">
      <Card>
        <div className="mb-3 flex flex-wrap items-center justify-between gap-3">
          <div>
            <p className="flex items-center gap-2 font-[Poppins-SemiBold] text-[16px]"><FaBed /> Room Types</p>
            <Muted>Rate per night and the maximum number of guests.</Muted>
          </div>
          <Button variant="primary" onClick={() => setEditing({})}><FaPlus size={11} /> New Room Type</Button>
        </div>
        {types.length === 0 ? (
          <Muted>No room types yet. Add one (e.g. STD Standard, DLX Deluxe), then assign it to the rooms below.</Muted>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full min-w-[560px] text-left font-[Poppins-Regular] text-[13px]">
              <thead>
                <tr className="font-[Poppins-SemiBold] text-[11px] uppercase tracking-[0.1em]" style={{ color: "var(--app-muted-text)" }}>
                  <th className="px-3 py-2">Code</th>
                  <th className="px-3 py-2">Name</th>
                  <th className="px-3 py-2 text-right">Rate</th>
                  <th className="px-3 py-2 text-right">Max guests</th>
                  <th className="px-3 py-2 text-right">Rooms</th>
                  <th className="px-3 py-2">Status</th>
                  <th className="px-3 py-2" />
                </tr>
              </thead>
              <tbody>
                {types.map((type) => (
                  <tr key={type.id} className="border-t" style={{ borderColor: "var(--app-border)" }}>
                    <td className="px-3 py-2 font-[Poppins-SemiBold]">{type.type_code}</td>
                    <td className="px-3 py-2">
                      {type.type_name}
                      {type.description ? <span className="block text-[11px]" style={{ color: "var(--app-muted-text)" }}>{type.description}</span> : null}
                    </td>
                    <td className="px-3 py-2 text-right">{peso(type.default_rate)}</td>
                    <td className="px-3 py-2 text-right">{type.max_guests}</td>
                    <td className="px-3 py-2 text-right">{type.room_count}</td>
                    <td className="px-3 py-2"><StatusPill status={type.status} /></td>
                    <td className="px-3 py-2 text-right">
                      <Button onClick={() => setEditing(type)}><FaEdit size={11} /> Edit</Button>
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
            <p className="font-[Poppins-SemiBold] text-[16px]">Assign Rooms</p>
            <Muted>
              Only rooms with a type appear on the Front Desk room rack and check-in (restaurant tables stay out).
              Select rooms, choose a type, then Assign.
            </Muted>
          </div>
          <div className="flex flex-wrap items-end gap-2">
            <select value={assignType} onChange={(e) => setAssignType(e.target.value)} className={fieldClass} style={{ ...fieldStyle(false), width: "auto" }} aria-label="Room type">
              <option value="">No type (not a hotel room)</option>
              {types.filter((type) => type.status === "Active").map((type) => (
                <option key={type.id} value={type.id}>{type.type_code} · {type.type_name}</option>
              ))}
            </select>
            <Button variant="primary" onClick={assign} disabled={busy || !selected.length}>
              {busy ? <FaSpinner className="animate-spin" /> : null} Assign ({selected.length})
            </Button>
          </div>
        </div>
        <ErrorBox message={error} />
        <div className="space-y-4">
          {(setup?.all_rooms || []).map((group) => {
            const allSelected = group.rooms.every((room) => selected.includes(room));
            return (
              <div key={group.floor}>
                <div className="mb-2 flex items-center gap-3">
                  <p className="font-[Poppins-SemiBold] text-[14px]">{group.floor}</p>
                  <button
                    type="button"
                    className="font-[Poppins-SemiBold] text-[12px] underline"
                    style={{ color: "var(--app-accent)" }}
                    onClick={() =>
                      setSelected((prev) =>
                        allSelected ? prev.filter((r) => !group.rooms.includes(r)) : [...new Set([...prev, ...group.rooms])],
                      )
                    }
                  >
                    {allSelected ? "Unselect floor" : "Select floor"}
                  </button>
                </div>
                <div className="grid grid-cols-2 gap-2 sm:grid-cols-3 md:grid-cols-5 lg:grid-cols-6">
                  {group.rooms.map((room) => {
                    const info = roomInfo[room];
                    const on = selected.includes(room);
                    return (
                      <label
                        key={room}
                        className="flex cursor-pointer items-start gap-2 rounded-xl border px-3 py-2"
                        style={{
                          borderColor: on ? "var(--app-accent)" : "var(--app-border)",
                          backgroundColor: on ? "var(--app-surface)" : "transparent",
                        }}
                      >
                        <input type="checkbox" className="mt-1" checked={on} onChange={() => toggle(room)} />
                        <span className="min-w-0">
                          <span className="block truncate font-[Poppins-SemiBold] text-[13px]">{room}</span>
                          <span className="block text-[11px]" style={{ color: info?.type_code ? "var(--app-text)" : "var(--app-muted-text)" }}>
                            {info?.type_code ? `${info.type_code} · ${peso(info.default_rate)}` : "No type"}
                            {occupied.has(room) ? " · occupied" : ""}
                          </span>
                        </span>
                      </label>
                    );
                  })}
                </div>
              </div>
            );
          })}
        </div>
      </Card>

      {editing ? (
        <RoomTypeModal
          apiHost={apiHost}
          roomType={editing.id ? editing : null}
          onClose={() => setEditing(null)}
          onSaved={(message) => {
            setEditing(null);
            onNotice(message);
          }}
        />
      ) : null}
    </div>
  );
};

export default RoomSetupTab;
