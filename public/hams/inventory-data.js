"use strict";

const demoMode = new URLSearchParams(location.search).get("demo") === "1";
const sampleRooms = demoMode ? [
  {
    number: "101",
    floor: "Floor 1",
    type: "Standard Queen",
    equipment: ["TV", "RC", "AC"],
  },
  {
    number: "102",
    floor: "Floor 1",
    type: "Standard Twin",
    equipment: ["TV", "RC", "AC", "KT"],
  },
  {
    number: "103",
    floor: "Floor 1",
    type: "Deluxe Queen",
    equipment: ["TV", "RC", "AC", "FR"],
  },
  {
    number: "201",
    floor: "Floor 2",
    type: "Deluxe King",
    equipment: ["TV", "RC", "AC", "FR", "KT"],
  },
  {
    number: "202",
    floor: "Floor 2",
    type: "Junior Suite",
    equipment: ["TV", "RC", "AC", "FR", "SF"],
  },
] : [];
const sampleEquipment = {
  TV: ["Smart TV", "Entertainment"],
  RC: ["TV remote", "Accessories"],
  AC: ["Aircon", "Climate control"],
  KT: ["Electric kettle", "Appliances"],
  FR: ["Mini fridge", "Appliances"],
  SF: ["Room safe", "Security"],
};
const sampleRepairs = demoMode ? [
  {tag:"102-AC-01", issue:"Fan runs, but the room does not cool.", stage:"Assigned"},
  {tag:"201-FR-01", issue:"Fridge does not maintain its temperature.", stage:"In Progress"},
  {tag:"101-RC-01", issue:"Volume buttons do not respond.", stage:"Reported"},
  {tag:"103-TV-01", issue:"Picture cuts out.", stage:"Resolved", action:"Replaced the HDMI cable."},
  {tag:"202-SF-01", issue:"Keypad stopped responding.", stage:"Verified", action:"Replaced keypad batteries."},
] : [];
const sampleAssets = sampleRooms.flatMap((room) =>
  room.equipment.map((code) => ({
    tag: room.number + "-" + code + "-01",
    room,
    name: sampleEquipment[code][0],
    category: sampleEquipment[code][1],
    status: sampleRepairs.some(r=>!["Verified","Resolved"].includes(r.stage) && r.tag===room.number+"-"+code+"-01") ? "For Maintenance" : "Deployed",
    condition: sampleRepairs.some(r=>!["Verified","Resolved"].includes(r.stage) && r.tag===room.number+"-"+code+"-01") ? "Defective" : "Working",
  }))
);
