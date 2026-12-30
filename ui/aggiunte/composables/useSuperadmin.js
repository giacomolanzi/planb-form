// Plan B Form: chi gestisce l'istanza. Il server controlla da sé, qui si nasconde soltanto.
export function useSuperadmin() {
  const { data: user } = useAuth().user()
  return computed(() => !!user.value?.admin)
}
