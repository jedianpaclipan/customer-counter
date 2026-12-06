const events = [['09:00','Entry',1],['09:08','Entry',2],['09:14','Exit',1],['09:21','Entry',2]];
let entries = 3, exits = 1, inside = 2;
function render() {
  const rows = document.getElementById('rows');
  rows.replaceChildren();
  for (const event of events.slice(-10).reverse()) {
    const tr = rows.insertRow();
    event.forEach(value => tr.insertCell().textContent = value);
  }
  document.getElementById('totals').textContent = 'Entries ' + entries + ' · Exits ' + exits + ' · Currently inside ' + inside;
}
function crossing(incoming) {
  if (incoming) { entries++; inside++; }
  else { exits++; inside = Math.max(0, inside - 1); }
  const time = new Date().toLocaleTimeString('en-GB', {timeZone:'Asia/Manila'});
  events.push([time, incoming ? 'Entry' : 'Exit', inside]);
  render();
}
document.getElementById('enter').onclick = () => crossing(true);
document.getElementById('exit').onclick = () => crossing(false);
render();
