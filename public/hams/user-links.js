// Opens the real users and permissions screen when a Property Admin picks "Users and permissions" in the workspace menu.
(function () {
  if (!window.hamsSession?.usersUrl) return;
  const open = () => location.hash.split("/")[2] === "users" && location.replace(hamsSession.usersUrl);
  addEventListener("hashchange", open);
  open();
})();
