// Opens the real HAMS screens from the workspace menu: "Users and permissions" (Property Admin), and "Activity history"
// (Property Admin) or "Technical audit logs" (Super Admin), which both open the who-did-what history.
(function () {
  const pages = { users: window.hamsSession?.usersUrl, activity: window.hamsSession?.historyUrl, audit: window.hamsSession?.historyUrl };
  const open = () => {
    const url = pages[location.hash.split("/")[2]];
    if (url) location.replace(url);
  };
  addEventListener("hashchange", open);
  open();
})();
