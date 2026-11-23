import { standaloneFetch } from "../utils/standaloneFetch";
import { readApiJsonResponse } from "../utils/apiJsonResponse";
import { useQuery } from "@tanstack/react-query";

const fetchData = async (url) => {
  const res = await standaloneFetch(url, {
    method: "GET",
    headers: {
      Authorization: "Bearer " + localStorage.getItem("access_token"),
    },
  });
  return readApiJsonResponse(res);
};

const useCustomQuery = (urls, qkey) =>
  useQuery({
    queryKey: [qkey], // Remove unnecessary backticks
    queryFn: () => fetchData(urls),
    keepPreviousData: true,
    // enabled: enabled,
    staleTime: 1 * 1000, // Remove extra '* 1'
    cacheTime: 1000,
  });

export default useCustomQuery;
